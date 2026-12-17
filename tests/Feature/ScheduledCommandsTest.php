<?php

namespace Tests\Feature;

use App\Console\Kernel;
use App\Domains\Billing\Services\StripeService;
use App\Domains\Comms\Services\NotificationService;
use App\Domains\CRM\Services\HealthScoreService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The scheduled console commands, run against an in-memory SQLite copy of the tables they touch. */
class ScheduledCommandsTest extends TestCase
{
    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const CUSTOMER = '50000000-0000-4000-8000-000000000005';
    private const PROPERTY = '60000000-0000-4000-8000-000000000006';

    /** @var array<int, array> */
    private array $emails = [];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('customers', function (Blueprint $t) { $t->string('id')->primary(); $t->string('user_id')->nullable(); $t->string('name'); $t->timestamps(); });
        Schema::create('customer_emails', function (Blueprint $t) { $t->string('id')->primary(); $t->string('customer_id'); $t->string('email_address'); $t->boolean('is_primary')->default(false); $t->timestamp('created_at')->nullable(); });
        Schema::create('service_contracts', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('customer_id'); $t->string('property_id'); $t->string('cadence');
            $t->date('start_date'); $t->date('end_date')->nullable(); $t->string('status')->default('active'); $t->timestamps();
        });
        Schema::create('jobs', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('customer_id'); $t->string('property_id'); $t->string('contract_id')->nullable();
            $t->string('status')->nullable(); $t->timestamp('scheduled_start')->nullable(); $t->timestamps();
        });
        Schema::create('notification_queue', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('customer_id'); $t->string('job_id')->nullable(); $t->string('channel');
            $t->string('contact_target'); $t->text('message_content'); $t->string('status')->nullable(); $t->timestamp('scheduled_for')->nullable(); $t->timestamp('created_at')->nullable();
        });
        Schema::create('inventory_items', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('name'); $t->string('sku'); $t->integer('quantity'); $t->integer('minimum_threshold'); $t->timestamps();
        });
        Schema::create('purchase_orders', function (Blueprint $t) { $t->string('id')->primary(); $t->string('tenant_id'); $t->string('item_id'); $t->integer('quantity'); $t->string('status'); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->string('id')->primary(); $t->string('tenant_id'); $t->string('email'); $t->string('role'); $t->string('password_hash')->default('x'); $t->timestamps(); });
        Schema::create('campaigns', function (Blueprint $t) { $t->string('id')->primary(); $t->string('tenant_id'); $t->string('name'); $t->timestamps(); });
        Schema::create('automated_followups', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('customer_id'); $t->string('campaign_id')->nullable(); $t->string('sequence_type')->default('post_service');
            $t->timestamp('scheduled_date'); $t->string('sent_status')->default('pending'); $t->timestamps();
        });
        DB::table('customers')->insert(['id' => self::CUSTOMER, 'name' => 'Pat Customer']);


        $this->instance(NotificationService::class, new class($this->emails) extends NotificationService {
            public function __construct(private array &$sent) {}
            public function sendEmail($to, $subject, $text, $html = null, $customerId = null)
            {
                if ($to === 'broken@example.com') throw new \Exception('SMTP down');
                $this->sent[] = compact('to', 'subject', 'text');
                return true;
            }
        });

        // StripeService needs a key to construct; auto-charge must not call it yet.
        $stripe = \Mockery::mock(StripeService::class);
        $stripe->shouldNotReceive('chargeCustomer');
        $this->instance(StripeService::class, $stripe);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function contract(string $id, string $cadence, string $start, string $status = 'active'): void
    {
        DB::table('service_contracts')->insert(['id' => $id, 'tenant_id' => self::TENANT, 'customer_id' => self::CUSTOMER, 'property_id' => self::PROPERTY, 'cadence' => $cadence, 'start_date' => $start, 'status' => $status]);
    }

    public static function cadences(): array
    {
        // Today is 2026-12-17. Each contract started on the 10th; the next visit falls in the 30-day horizon.
        return [
            'monthly' => ['MONTHLY', '2026-11-10', '2027-01-10'],
            'bi-monthly' => ['BI_MONTHLY', '2026-10-20', '2026-12-20'],
            'quarterly' => ['QUARTERLY', '2026-09-25', '2026-12-25'],
            'semi-annual' => ['SEMI_ANNUALLY', '2026-06-30', '2026-12-30'],
            'annual' => ['ANNUALLY', '2025-12-28', '2026-12-28'],
            'starts in the horizon' => ['MONTHLY', '2026-12-20', '2026-12-20'],
        ];
    }

    #[DataProvider('cadences')]
    public function test_jobs_generate_schedules_the_next_visit_and_queues_an_email(string $cadence, string $start, string $expected): void
    {
        Carbon::setTestNow('2026-12-17 08:00:00');
        $this->contract('70000000-0000-4000-8000-000000000007', $cadence, $start);
        DB::table('customer_emails')->insert(['id' => 'e1', 'customer_id' => self::CUSTOMER, 'email_address' => 'pat@example.com', 'is_primary' => true]);

        $this->artisan('jobs:generate')->assertExitCode(0);

        $job = DB::table('jobs')->sole();
        $this->assertSame($expected, substr($job->scheduled_start, 0, 10));
        $this->assertSame('scheduled', $job->status);
        $note = DB::table('notification_queue')->sole();
        $this->assertSame([$job->id, 'EMAIL', 'pat@example.com', 'pending'], [$note->job_id, $note->channel, $note->contact_target, $note->status]);
        $this->assertStringContainsString($expected, $note->message_content);
    }

    public function test_jobs_generate_is_idempotent_and_skips_far_one_time_and_inactive_contracts(): void
    {
        Carbon::setTestNow('2026-12-17 08:00:00');
        $this->contract('70000000-0000-4000-8000-000000000001', 'MONTHLY', '2026-12-01');
        $this->contract('70000000-0000-4000-8000-000000000002', 'ONE_TIME', '2026-01-01');
        $this->contract('70000000-0000-4000-8000-000000000003', 'ANNUALLY', '2026-03-01');
        $this->contract('70000000-0000-4000-8000-000000000004', 'MONTHLY', '2026-12-20', 'cancelled');

        $this->artisan('jobs:generate')->assertExitCode(0);
        $this->artisan('jobs:generate')->assertExitCode(0);

        $this->assertSame(['70000000-0000-4000-8000-000000000001'], DB::table('jobs')->pluck('contract_id')->all());
        // No primary email: the notice is addressed to the customer's name instead.
        $this->assertSame('Pat Customer', DB::table('notification_queue')->sole()->contact_target);
    }

    public function test_pre_visit_reminders_report_what_sql_queued(): void
    {
        DB::shouldReceive('selectOne')->once()->with('SELECT queue_visit_reminders() AS result')->andReturn((object) ['result' => '{"queued":3}']);
        $this->artisan('notifications:pre-visit')->expectsOutput('Visit reminders queued: {"queued":3}')->assertExitCode(0);
    }

    public function test_pre_visit_reminders_encode_non_string_results(): void
    {
        DB::shouldReceive('selectOne')->once()->andReturn((object) ['result' => ['queued' => 0]]);
        $this->artisan('notifications:pre-visit')->expectsOutput('Visit reminders queued: {"queued":0}')->assertExitCode(0);
    }

    public function test_pre_visit_reminders_fail_with_exit_code_1(): void
    {
        DB::shouldReceive('selectOne')->once()->andThrow(new \RuntimeException('function queue_visit_reminders() does not exist'));
        $this->artisan('notifications:pre-visit')->expectsOutputToContain('Error queueing visit reminders')->assertExitCode(1);
    }

    public function test_low_stock_drafts_one_purchase_order_and_alerts_super_admins(): void
    {
        DB::table('inventory_items')->insert([
            ['id' => 'i-low', 'tenant_id' => self::TENANT, 'name' => 'Bifenthrin', 'sku' => 'BIF-1', 'quantity' => 2, 'minimum_threshold' => 8],
            ['id' => 'i-ok', 'tenant_id' => self::TENANT, 'name' => 'Traps', 'sku' => 'TRP-1', 'quantity' => 50, 'minimum_threshold' => 8],
            ['id' => 'i-ordered', 'tenant_id' => self::TENANT, 'name' => 'Bait', 'sku' => 'BAI-1', 'quantity' => 0, 'minimum_threshold' => 3],
        ]);
        DB::table('purchase_orders')->insert(['id' => 'po-open', 'tenant_id' => self::TENANT, 'item_id' => 'i-ordered', 'quantity' => 10, 'status' => 'ordered']);
        DB::table('users')->insert([
            ['id' => 'u1', 'tenant_id' => self::TENANT, 'email' => 'owner@example.com', 'role' => 'SUPER_ADMIN'],
            ['id' => 'u2', 'tenant_id' => self::TENANT, 'email' => 'tech@example.com', 'role' => 'TECHNICIAN'],
        ]);

        $this->artisan('inventory:check-low-stock')->assertExitCode(0);
        $this->artisan('inventory:check-low-stock')->assertExitCode(0);

        $po = DB::table('purchase_orders')->where('item_id', 'i-low')->sole();
        $this->assertSame([16, 'draft'], [(int) $po->quantity, $po->status]);
        $this->assertSame(2, DB::table('purchase_orders')->count());
        $this->assertCount(1, $this->emails);
        $this->assertSame('owner@example.com', $this->emails[0]['to']);
        $this->assertStringContainsString('BIF-1', $this->emails[0]['text']);
    }

    public function test_low_stock_suggests_at_least_ten_units(): void
    {
        DB::table('inventory_items')->insert(['id' => 'i-tiny', 'tenant_id' => self::TENANT, 'name' => 'Gloves', 'sku' => 'GLV', 'quantity' => 0, 'minimum_threshold' => 1]);
        $this->artisan('inventory:check-low-stock')->assertExitCode(0);
        $this->assertSame(10, (int) DB::table('purchase_orders')->sole()->quantity);
    }

    public function test_follow_ups_send_due_emails_and_mark_failures(): void
    {
        Carbon::setTestNow('2026-12-17 09:00:00');
        $other = '50000000-0000-4000-8000-000000000099';
        $broken = '50000000-0000-4000-8000-000000000098';
        DB::table('customers')->insert([['id' => $other, 'name' => 'No Email'], ['id' => $broken, 'name' => 'Bounce']]);
        DB::table('customer_emails')->insert([
            ['id' => 'e1', 'customer_id' => self::CUSTOMER, 'email_address' => 'pat@example.com', 'is_primary' => true],
            ['id' => 'e2', 'customer_id' => $broken, 'email_address' => 'broken@example.com', 'is_primary' => true],
        ]);
        DB::table('campaigns')->insert(['id' => 'c1', 'tenant_id' => self::TENANT, 'name' => 'Spring Promo']);
        DB::table('automated_followups')->insert([
            ['id' => 'f-due', 'tenant_id' => self::TENANT, 'customer_id' => self::CUSTOMER, 'campaign_id' => 'c1', 'scheduled_date' => '2026-12-16 09:00:00', 'sent_status' => 'pending'],
            ['id' => 'f-no-email', 'tenant_id' => self::TENANT, 'customer_id' => $other, 'campaign_id' => null, 'scheduled_date' => '2026-12-16 09:00:00', 'sent_status' => 'pending'],
            ['id' => 'f-throws', 'tenant_id' => self::TENANT, 'customer_id' => $broken, 'campaign_id' => null, 'scheduled_date' => '2026-12-16 09:00:00', 'sent_status' => 'pending'],
            ['id' => 'f-later', 'tenant_id' => self::TENANT, 'customer_id' => self::CUSTOMER, 'campaign_id' => 'c1', 'scheduled_date' => '2026-12-20 09:00:00', 'sent_status' => 'pending'],
        ]);

        $this->artisan('marketing:process-followups')->assertExitCode(0);

        $this->assertSame(
            ['f-due' => 'sent', 'f-later' => 'pending', 'f-no-email' => 'failed', 'f-throws' => 'failed'],
            DB::table('automated_followups')->orderBy('id')->pluck('sent_status', 'id')->all()
        );
        $this->assertCount(1, $this->emails);
        $this->assertSame('Follow up from Spring Promo', $this->emails[0]['subject']);
        $this->assertStringContainsString('Hello Pat Customer', $this->emails[0]['text']);
    }

    public function test_health_scores_command_reports_success_and_errors(): void
    {
        $service = \Mockery::mock(HealthScoreService::class);
        $service->shouldReceive('calculateForAllCustomers')->once();
        $this->instance(HealthScoreService::class, $service);
        $this->artisan('health-scores:calculate')->expectsOutput('Completed nightly health score calculation.');

        $failing = \Mockery::mock(HealthScoreService::class);
        $failing->shouldReceive('calculateForAllCustomers')->once()->andThrow(new \Exception('db offline'));
        $this->instance(HealthScoreService::class, $failing);
        $this->artisan('health-scores:calculate')->expectsOutput('Error calculating health scores: db offline');
    }

    public function test_auto_charge_is_registered_but_charges_nothing_yet(): void
    {
        $this->artisan('billing:auto-charge')->expectsOutput('Running auto-charge recurring contracts...');
    }

    private const SCHEDULED = ['notifications:process', 'notifications:pre-visit', 'health-scores:calculate', 'jobs:generate', 'billing:auto-charge', 'inventory:check-low-stock', 'marketing:process-followups'];

    /** @return list<string> the artisan commands on the application's own schedule */
    private function scheduledCommands(): array
    {
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        return array_map(fn ($event) => preg_replace("/^.*artisan'? /", '', $event->command), $this->app->make(Schedule::class)->events());
    }

    public function test_bootstrap_registers_and_schedules_every_command(): void
    {
        $registered = array_keys(\Illuminate\Support\Facades\Artisan::all());
        foreach (self::SCHEDULED as $name) {
            $this->assertContains($name, $registered);
        }
        $this->assertEqualsCanonicalizing(self::SCHEDULED, $this->scheduledCommands());
    }

    public function test_background_jobs_can_be_switched_off(): void
    {
        config(['app.background_jobs' => false]);
        $this->assertSame([], $this->scheduledCommands());
    }

    public function test_kernel_and_bootstrap_share_one_schedule(): void
    {
        $schedule = new Schedule();
        (fn () => $this->schedule($schedule))->call($this->app->make(Kernel::class));
        $this->assertSame(Kernel::COMMANDS, (fn () => $this->commands)->call($this->app->make(Kernel::class)));
        $this->assertCount(count(self::SCHEDULED), $schedule->events());
    }
}
