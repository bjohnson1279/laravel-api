<?php

namespace Tests\Feature;

use App\Application\CRM\CalculateCustomerHealthScoreUseCase;
use App\Application\CRM\GetCustomerListUseCase;
use App\Domains\CRM\Controllers\CustomerController;
use App\Infrastructure\CRM\EloquentCustomerRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

/** CustomerController and the CRM application layer over EloquentCustomerRepository. */
class CustomerProfilesTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const OTHER = '10000000-0000-4000-8000-000000000099';
    private const PAT = '50000000-0000-4000-8000-000000000001';
    private const SAM = '50000000-0000-4000-8000-000000000002';
    private const FOREIGN = '50000000-0000-4000-8000-000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $this->canonicalTables('users', 'customers', 'properties', 'service_contracts', 'jobs', 'contact_logs', 'internal_notes', 'notification_preferences', 'customer_health_scores');
        DB::table('users')->insert([
            ['id' => 'u-pat', 'tenant_id' => self::TENANT, 'email' => 'pat@example.com', 'password_hash' => 'x', 'role' => 'CUSTOMER'],
            ['id' => 'u-sam', 'tenant_id' => self::TENANT, 'email' => 'not an email', 'password_hash' => 'x', 'role' => 'CUSTOMER'],
            ['id' => 'u-csr', 'tenant_id' => self::TENANT, 'email' => 'csr@example.com', 'password_hash' => 'x', 'role' => 'CUSTOMER_SERVICE_REP'],
            ['id' => 'u-x', 'tenant_id' => self::OTHER, 'email' => 'x@example.com', 'password_hash' => 'x', 'role' => 'CUSTOMER'],
        ]);
        DB::table('customers')->insert([
            ['id' => self::PAT, 'user_id' => 'u-pat', 'name' => 'Pat', 'created_at' => '2026-12-02 00:00:00'],
            ['id' => self::SAM, 'user_id' => 'u-sam', 'name' => 'Sam', 'created_at' => '2026-12-01 00:00:00'],
            ['id' => self::FOREIGN, 'user_id' => 'u-x', 'name' => 'Elsewhere', 'created_at' => '2026-12-03 00:00:00'],
        ]);
        DB::table('properties')->insert([
            ['id' => 'p1', 'customer_id' => self::PAT, 'address' => '1 Main', 'city' => 'Lehi', 'state' => 'UT', 'zip_code' => '84043'],
            ['id' => 'p-bad', 'customer_id' => self::PAT, 'address' => '   ', 'city' => null, 'state' => null, 'zip_code' => null],
        ]);
        DB::table('jobs')->insert([
            ['id' => 'j2', 'tenant_id' => self::TENANT, 'customer_id' => self::PAT, 'property_id' => 'p1', 'scheduled_start' => '2026-12-20 09:00:00'],
            ['id' => 'j1', 'tenant_id' => self::TENANT, 'customer_id' => self::PAT, 'property_id' => 'p1', 'scheduled_start' => '2026-12-10 09:00:00'],
        ]);
        DB::table('contact_logs')->insert(['id' => 'l1', 'tenant_id' => self::TENANT, 'customer_id' => self::PAT, 'user_id' => 'u-csr', 'channel' => 'PHONE', 'direction' => 'INBOUND', 'summary' => 'Called', 'chronological_timestamp' => '2026-12-01 00:00:00']);
        DB::table('internal_notes')->insert(['id' => 'n1', 'tenant_id' => self::TENANT, 'customer_id' => self::PAT, 'author_id' => 'u-csr', 'note_text' => 'Dog in yard', 'created_at' => '2026-12-01 00:00:00']);
    }

    private function request(string $method = 'GET', array $data = [], string $tenant = self::TENANT): Request
    {
        $request = Request::create('/api/v1/customers', $method, $data);
        $request->attributes->set('tenant_id', $tenant);
        return $request;
    }

    public function test_index_and_show_are_tenant_scoped_with_related_records(): void
    {
        $customers = new CustomerController();
        $this->assertEqualsCanonicalizing(['Pat', 'Sam'], array_column($customers->index($this->request())->getData(true), 'name'));

        $pat = $customers->show($this->request(), self::PAT)->getData(true);
        $this->assertSame(['j1', 'j2'], array_column($pat['jobs'], 'id'));
        $this->assertSame('csr@example.com', $pat['contact_logs'][0]['user']['email']);
        $this->assertSame('csr@example.com', $pat['internal_notes'][0]['author']['email']);
        $this->assertSame(404, $customers->show($this->request(), self::FOREIGN)->getStatusCode());
    }

    public function test_preferences_default_then_update_and_persist(): void
    {
        $customers = new CustomerController();
        $this->assertSame(['smsEnabled' => true, 'emailEnabled' => true, 'voiceEnabled' => false, 'pushEnabled' => false, 'quietHoursStart' => null, 'quietHoursEnd' => null, 'optOutTimestamp' => null],
            $customers->getPreferences($this->request(), self::PAT)->getData(true));

        $updated = $customers->updatePreferences($this->request('PUT', ['smsEnabled' => false, 'emailEnabled' => false, 'quietHoursStart' => '21:00']), self::PAT)->getData(true);
        $this->assertSame([false, false, '21:00'], [$updated['smsEnabled'], $updated['emailEnabled'], $updated['quietHoursStart']]);
        $this->assertNotNull($updated['optOutTimestamp']);

        $stored = DB::table('notification_preferences')->where('customer_id', self::PAT)->sole();
        $this->assertSame([0, 0, '21:00'], [(int) $stored->sms_enabled, (int) $stored->email_enabled, $stored->quiet_hours_start]);
        $reloaded = $customers->getPreferences($this->request(), self::PAT)->getData(true);
        $this->assertSame([false, '21:00', $updated['optOutTimestamp']], [$reloaded['smsEnabled'], $reloaded['quietHoursStart'], $reloaded['optOutTimestamp']]);

        $customers->updatePreferences($this->request('PUT', ['emailEnabled' => true]), self::PAT);
        $this->assertSame(1, (int) DB::table('notification_preferences')->where('customer_id', self::PAT)->value('email_enabled'));
        $this->assertSame(1, DB::table('notification_preferences')->count());
    }

    public function test_preferences_for_another_tenants_customer_are_404(): void
    {
        $customers = new CustomerController();
        $this->assertSame(404, $customers->getPreferences($this->request(), self::FOREIGN)->getStatusCode());
        $this->assertSame(404, $customers->updatePreferences($this->request('PUT', ['smsEnabled' => false]), self::FOREIGN)->getStatusCode());
    }

    public function test_customer_list_use_case_skips_bad_emails_and_addresses(): void
    {
        $list = (new GetCustomerListUseCase(new EloquentCustomerRepository()))->execute(self::TENANT);
        $this->assertSame(['Pat', 'Sam'], array_column($list, 'name'));
        $this->assertSame(['pat@example.com', 1, 'Lehi'], [$list[0]['email'], $list[0]['propertyCount'], $list[0]['properties'][0]['city']]);
        $this->assertNull($list[1]['email']);
        $this->assertCount(3, (new EloquentCustomerRepository())->findAll());
    }

    public function test_health_score_use_case_saves_the_latest_score(): void
    {
        $repo = new EloquentCustomerRepository();
        $useCase = new CalculateCustomerHealthScoreUseCase($repo);
        $result = $useCase->execute(self::PAT, self::TENANT, 2, false, true, 8.0);
        $this->assertSame([45, 'medium'], [$result['score'], $result['riskLevel']]);

        $stored = DB::table('customer_health_scores')->sole();
        $this->assertSame([45, 'medium'], [(int) $stored->score, $stored->risk_level]);
        $customer = $repo->findById(self::PAT, self::TENANT);
        $this->assertSame([45, ['unpaidInvoices', 'activeContract', 'serviceInactivity', 'recentContact']], [$customer->getHealthScore()->score, array_keys($customer->getHealthScore()->factors)]);

        $this->expectException(InvalidArgumentException::class);
        $useCase->execute(self::FOREIGN, self::TENANT, 0, true, true, 1.0);
    }
}
