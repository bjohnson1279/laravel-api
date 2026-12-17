<?php

namespace Tests\Feature;

use App\Domains\Comms\Commands\ProcessNotificationQueue;
use App\Domains\Comms\Services\NotificationService;
use App\Domains\Sales\Controllers\MarketingController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

/** Queue delivery per channel and quiet hours, NotificationService transports, and campaigns. */
class NotificationDeliveryTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const CUSTOMER = '50000000-0000-4000-8000-000000000001';

    /** @var list<array> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 12:30:00');
        putenv('UNSUBSCRIBE_SECRET=unit-secret');
        putenv('PUBLIC_API_URL=https://api.example.test');
        $this->canonicalTables('notification_queue', 'notification_preferences', 'campaigns');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        putenv('UNSUBSCRIBE_SECRET');
        putenv('PUBLIC_API_URL');
        parent::tearDown();
    }

    public static function quietHours(): array
    {
        $at = fn (string $hm) => new \DateTimeImmutable("2026-12-17 $hm:00", new \DateTimeZone('UTC'));
        return [
            'inside a daytime window' => ['12:00', '13:00', $at('12:30'), true],
            'at the window end' => ['12:00', '13:00', $at('13:00'), false],
            'overnight, late' => ['22:00', '07:00', $at('23:15'), true],
            'overnight, early' => ['22:00', '07:00', $at('06:59'), true],
            'overnight, daytime' => ['22:00', '07:00', $at('12:00'), false],
            'seconds are ignored' => ['21:00:00', '08:00:00', $at('21:00'), true],
            'DateTime bounds' => [$at('09:00'), $at('10:00'), $at('09:30'), true],
            'empty window' => ['09:00', '09:00', $at('09:00'), false],
            'unset' => [null, '07:00', $at('06:00'), false],
            'garbage' => ['late', '07:00', $at('06:00'), false],
        ];
    }

    #[DataProvider('quietHours')]
    public function test_quiet_hours(mixed $start, mixed $end, \DateTimeImmutable $now, bool $quiet): void
    {
        $this->assertSame($quiet, ProcessNotificationQueue::isWithinQuietHours($start, $end, $now));
    }

    private function queue(string $id, string $channel, string $target = '+18015550100', ?string $customer = self::CUSTOMER): void
    {
        DB::table('notification_queue')->insert(['id' => $id, 'tenant_id' => self::TENANT, 'customer_id' => $customer, 'channel' => $channel,
            'contact_target' => $target, 'message_content' => "hello $channel", 'status' => 'pending', 'scheduled_for' => '2026-12-17 12:00:00']);
    }

    private function run_queue(): void
    {
        $sent = &$this->sent;
        $service = new class($sent) extends NotificationService {
            public function __construct(private array &$sent) {}
            public function sendSMS($to, $body) { if ($to === 'broken') throw new \RuntimeException('Twilio 21211'); $this->sent[] = ['SMS', $to, $body]; return []; }
            public function sendRobocall($to, $message) { $this->sent[] = ['VOICE', $to, $message]; return []; }
            public function sendEmail($to, $subject, $text, $html = null, $customerId = null) { $this->sent[] = ['EMAIL', $to, $text]; return []; }
        };
        $this->assertSame(0, (new ProcessNotificationQueue())->handle($service));
    }

    private function statuses(): array
    {
        return DB::table('notification_queue')->orderBy('id')->pluck('status', 'id')->all();
    }

    public function test_each_channel_is_delivered_and_failures_are_logged(): void
    {
        DB::table('notification_preferences')->insert(['id' => 'p1', 'customer_id' => self::CUSTOMER, 'sms_enabled' => true, 'email_enabled' => true, 'voice_enabled' => true]);
        $this->queue('n1', 'SMS');
        $this->queue('n2', 'VOICE');
        $this->queue('n3', 'PUSH');
        $this->queue('n4', 'SMS', 'broken');

        $this->run_queue();
        $this->assertSame([['SMS', '+18015550100', 'hello SMS'], ['VOICE', '+18015550100', 'hello VOICE']], $this->sent);
        $this->assertSame(['n1' => 'completed', 'n2' => 'completed', 'n3' => 'completed', 'n4' => 'failed'], $this->statuses());
        $this->assertSame('Twilio 21211', DB::table('notification_queue')->where('id', 'n4')->value('error_log'));
    }

    public function test_quiet_hours_put_the_message_back_in_the_queue(): void
    {
        DB::table('notification_preferences')->insert(['id' => 'p1', 'customer_id' => self::CUSTOMER, 'quiet_hours_start' => '12:00', 'quiet_hours_end' => '13:00', 'sms_enabled' => true]);
        $this->queue('n1', 'SMS');
        $this->queue('n2', 'SMS', '+18015550199', '50000000-0000-4000-8000-000000000002');

        $this->run_queue();
        $this->assertSame(['n1' => 'pending', 'n2' => 'completed'], $this->statuses());

        Carbon::setTestNow('2026-12-17 13:05:00');
        $this->assertFalse(ProcessNotificationQueue::isWithinQuietHours('12:00', '13:00', new \DateTimeImmutable('2026-12-17 13:05:00')));
    }

    public function test_sms_and_calls_go_through_twilio(): void
    {
        $calls = [];
        $service = new NotificationService();
        $twilio = new class($calls) {
            public object $messages;
            public object $calls;
            public function __construct(array &$log)
            {
                $this->messages = new class($log) { public function __construct(private array &$log) {} public function create($to, $opts) { $this->log[] = ['sms', $to, $opts]; return (object) ['sid' => 'SM1']; } };
                $this->calls = new class($log) { public function __construct(private array &$log) {} public function create($to, $from, $opts) { $this->log[] = ['call', $to, $from, $opts]; return (object) ['sid' => 'CA1']; } };
            }
        };
        (fn () => $this->twilioClient = $twilio)->call($service);

        $this->assertSame(['success' => true, 'messageId' => 'SM1'], $service->sendSMS('+18015550100', 'Tech on the way'));
        $this->assertSame(['success' => true, 'callId' => 'CA1'], $service->sendRobocall('+18015550100', 'Your visit is tomorrow'));
        $this->assertSame(['body' => 'Tech on the way', 'from' => '+1234567890'], ['body' => $calls[0][2]['body'], 'from' => $calls[0][2]['from']]);
        $this->assertStringContainsString('<Say>Your visit is tomorrow. Press 1', $calls[1][3]['twiml']);
    }

    public function test_customer_email_carries_unsubscribe_headers_and_footer(): void
    {
        $messages = [];
        Event::listen(MessageSending::class, function (MessageSending $e) use (&$messages) { $messages[] = $e->message; });

        (new NotificationService())->sendEmail('pat@example.com', 'Visit booked', 'See you Tuesday', null, self::CUSTOMER);
        (new NotificationService())->sendEmail('ops@example.com', 'Low stock', 'Reorder gloves');

        $this->assertCount(2, $messages);
        $this->assertSame('Visit booked', $messages[0]->getSubject());
        $this->assertStringContainsString('Unsubscribe from these emails: https://api.example.test/', $messages[0]->getTextBody());
        $this->assertTrue($messages[0]->getHeaders()->has('List-Unsubscribe'));
        $this->assertFalse($messages[1]->getHeaders()->has('List-Unsubscribe'), 'Internal email has no unsubscribe link');
        $this->assertSame('Reorder gloves', $messages[1]->getTextBody());
    }

    public function test_campaigns_are_created_as_drafts_for_the_callers_tenant(): void
    {
        $request = fn (string $method, array $data = []) => tap(Request::create('/api/v1/marketing/campaigns', $method, $data), fn ($r) => $r->setUserResolver(fn () => (object) ['tenant_id' => self::TENANT]));
        $marketing = new MarketingController();
        $created = $marketing->createCampaign($request('POST', ['name' => 'Spring aeration', 'budget' => 500]));
        $this->assertSame([201, 'draft', self::TENANT], [$created->getStatusCode(), $created->getData(true)['status'], $created->getData(true)['tenant_id']]);
        DB::table('campaigns')->insert(['id' => 'other', 'tenant_id' => '10000000-0000-4000-8000-000000000002', 'name' => 'Not ours', 'status' => 'draft']);
        $this->assertSame(['Spring aeration'], array_column($marketing->getCampaigns($request('GET'))->getData(true), 'name'));
    }
}
