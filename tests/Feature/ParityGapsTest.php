<?php

namespace Tests\Feature;

use App\Domains\Dispatch\Controllers\InventoryController;
use App\Domains\Dispatch\Controllers\RoutingController;
use App\Domains\Dispatch\Services\RoutingService;
use App\Domains\Sales\Controllers\MarketingController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Routes added to close REST parity gaps with shared/contracts/openapi.yaml. */
class ParityGapsTest extends TestCase
{
    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const OTHER = '10000000-0000-4000-8000-000000000002';
    private const CUSTOMER = '30000000-0000-4000-8000-000000000001';
    private const FOREIGN_CUSTOMER = '30000000-0000-4000-8000-000000000002';
    private const CAMPAIGN = '40000000-0000-4000-8000-000000000001';
    private const FOREIGN_CAMPAIGN = '40000000-0000-4000-8000-000000000002';
    private const ITEM = '50000000-0000-4000-8000-000000000001';
    private const FOREIGN_ITEM = '50000000-0000-4000-8000-000000000002';
    private const JOB = '60000000-0000-4000-8000-000000000001';
    private const FOREIGN_JOB = '60000000-0000-4000-8000-000000000002';
    private const TECH = '70000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        // Minimal copies of the canonical tables these routes touch.
        Schema::create('users', fn (Blueprint $t) => [$t->string('id')->primary(), $t->string('tenant_id')]);
        Schema::create('customers', fn (Blueprint $t) => [$t->string('id')->primary(), $t->string('user_id')]);
        Schema::create('campaigns', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('name'); $t->string('status')->nullable();
            $t->decimal('budget', 10, 2)->nullable(); $t->date('start_date')->nullable(); $t->date('end_date')->nullable(); $t->timestamps();
        });
        Schema::create('automated_followups', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('customer_id'); $t->string('campaign_id')->nullable();
            $t->string('sequence_type'); $t->timestamp('scheduled_date'); $t->string('sent_status')->nullable(); $t->timestamps();
        });
        Schema::create('inventory_items', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('name'); $t->string('sku')->nullable();
            $t->integer('quantity')->default(0); $t->integer('minimum_threshold')->default(10); $t->timestamps();
        });
        Schema::create('jobs', fn (Blueprint $t) => [$t->string('id')->primary(), $t->string('tenant_id')]);
        Schema::create('technicians', fn (Blueprint $t) => [$t->string('id')->primary()]);
        Schema::create('chemical_application_logs', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('job_id'); $t->string('technician_id'); $t->string('inventory_item_id')->nullable();
            $t->string('chemical_name'); $t->decimal('quantity_used', 10, 2); $t->string('unit'); $t->timestamp('applied_at')->nullable();
        });

        DB::table('users')->insert([['id' => 'u1', 'tenant_id' => self::TENANT], ['id' => 'u2', 'tenant_id' => self::OTHER]]);
        DB::table('customers')->insert([['id' => self::CUSTOMER, 'user_id' => 'u1'], ['id' => self::FOREIGN_CUSTOMER, 'user_id' => 'u2']]);
        DB::table('campaigns')->insert([
            ['id' => self::CAMPAIGN, 'tenant_id' => self::TENANT, 'name' => 'Spring Blitz'],
            ['id' => self::FOREIGN_CAMPAIGN, 'tenant_id' => self::OTHER, 'name' => 'Theirs'],
        ]);
        DB::table('inventory_items')->insert([
            ['id' => self::ITEM, 'tenant_id' => self::TENANT, 'name' => 'Bifenthrin', 'quantity' => 10],
            ['id' => self::FOREIGN_ITEM, 'tenant_id' => self::OTHER, 'name' => 'Theirs', 'quantity' => 10],
        ]);
        DB::table('jobs')->insert([['id' => self::JOB, 'tenant_id' => self::TENANT], ['id' => self::FOREIGN_JOB, 'tenant_id' => self::OTHER]]);
        DB::table('technicians')->insert([['id' => self::TECH]]);
        DB::table('chemical_application_logs')->insert([
            ['id' => 'log-1', 'job_id' => self::JOB, 'technician_id' => self::TECH, 'chemical_name' => 'Bifenthrin', 'quantity_used' => 1.5, 'unit' => 'oz', 'applied_at' => '2027-01-02 10:00:00'],
            ['id' => 'log-2', 'job_id' => self::JOB, 'technician_id' => self::TECH, 'chemical_name' => 'Fipronil', 'quantity_used' => 2, 'unit' => 'oz', 'applied_at' => '2027-01-03 10:00:00'],
            ['id' => 'log-3', 'job_id' => self::FOREIGN_JOB, 'technician_id' => self::TECH, 'chemical_name' => 'Theirs', 'quantity_used' => 1, 'unit' => 'oz', 'applied_at' => '2027-01-04 10:00:00'],
        ]);
    }

    private function request(string $method = 'GET', array $data = [], ?string $tenant = self::TENANT): Request
    {
        $request = $method === 'GET'
            ? Request::create('/api/v1/test', 'GET', $data)
            : Request::create('/api/v1/test', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode((object) $data));
        if ($tenant) $request->attributes->set('tenant_id', $tenant);
        return $request;
    }

    private function statusOf(callable $call): int
    {
        try { $call(); } catch (HttpException $e) { return $e->getStatusCode(); } catch (ValidationException $e) { return 422; }
        return 200;
    }

    public function test_routes_are_registered(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->flatMap(fn ($r) => array_map(fn ($m) => "$m /".$r->uri(), $r->methods()))->all();
        foreach ([
            'GET /api/v1/inventory/orders', 'POST /api/v1/inventory/orders', 'PATCH /api/v1/inventory/items/{id}/quantity',
            'GET /api/v1/inventory/chemical-logs', 'GET /api/v1/marketing/campaigns/{id}', 'POST /api/v1/marketing/followups',
            'POST /api/v1/routing/optimize',
        ] as $route) {
            $this->assertContains($route, $routes);
        }
    }

    public function test_update_item_quantity_is_tenant_scoped(): void
    {
        $response = (new InventoryController)->updateItemQuantity($this->request('PATCH', ['quantityDelta' => -3]), self::ITEM);
        $this->assertSame(7, $response->getData(true)['quantity']);
        $this->assertSame(7, DB::table('inventory_items')->where('id', self::ITEM)->value('quantity'));

        $this->assertSame(404, $this->statusOf(fn () => (new InventoryController)->updateItemQuantity($this->request('PATCH', ['quantityDelta' => 1]), self::FOREIGN_ITEM)));
        $this->assertSame(10, DB::table('inventory_items')->where('id', self::FOREIGN_ITEM)->value('quantity'));
        $this->assertSame(422, $this->statusOf(fn () => (new InventoryController)->updateItemQuantity($this->request('PATCH', ['quantityDelta' => 'lots']), self::ITEM)));
        $this->assertSame(401, $this->statusOf(fn () => (new InventoryController)->updateItemQuantity($this->request('PATCH', ['quantityDelta' => 1], null), self::ITEM)));
    }

    public function test_chemical_logs_are_tenant_scoped_newest_first_and_filterable(): void
    {
        $logs = (new InventoryController)->getChemicalLogs($this->request())->getData(true);
        $this->assertSame(['log-2', 'log-1'], array_column($logs, 'id'));

        $filtered = (new InventoryController)->getChemicalLogs($this->request('GET', ['jobId' => self::FOREIGN_JOB]))->getData(true);
        $this->assertSame([], $filtered);
        $byTech = (new InventoryController)->getChemicalLogs($this->request('GET', ['technicianId' => self::TECH]))->getData(true);
        $this->assertCount(2, $byTech);
        $this->assertSame(422, $this->statusOf(fn () => (new InventoryController)->getChemicalLogs($this->request('GET', ['jobId' => 'nope']))));
    }

    public function test_campaign_by_id(): void
    {
        $campaign = (new MarketingController)->getCampaign($this->request(), self::CAMPAIGN)->getData(true);
        $this->assertSame('Spring Blitz', $campaign['name']);
        $this->assertSame(404, $this->statusOf(fn () => (new MarketingController)->getCampaign($this->request(), self::FOREIGN_CAMPAIGN)));
    }

    public function test_schedule_followup(): void
    {
        $response = (new MarketingController)->scheduleFollowup($this->request('POST', [
            'customerId' => self::CUSTOMER, 'campaignId' => self::CAMPAIGN, 'sequenceType' => ' winback ', 'scheduledDate' => '2027-02-01T15:00:00Z',
        ]));
        $this->assertSame(201, $response->getStatusCode());
        $row = DB::table('automated_followups')->first();
        $this->assertSame(self::TENANT, $row->tenant_id);
        $this->assertSame(self::CAMPAIGN, $row->campaign_id);
        $this->assertSame('winback', $row->sequence_type);
        $this->assertSame('pending', $row->sent_status);

        $noCampaign = (new MarketingController)->scheduleFollowup($this->request('POST', [
            'customerId' => self::CUSTOMER, 'sequenceType' => 'review', 'scheduledDate' => '2027-02-01',
        ]));
        $this->assertSame(201, $noCampaign->getStatusCode());
        $this->assertNull($noCampaign->getData(true)['campaign_id']);
    }

    public function test_schedule_followup_rejects_bad_input_and_other_tenants(): void
    {
        $good = ['customerId' => self::CUSTOMER, 'sequenceType' => 'x', 'scheduledDate' => '2027-02-01'];
        foreach ([
            [['customerId' => 'x'] + $good, 422],
            [['campaignId' => 'x'] + $good, 422],
            [['sequenceType' => str_repeat('x', 101)] + $good, 422],
            [['scheduledDate' => 'later'] + $good, 422],
            [['customerId' => self::FOREIGN_CUSTOMER] + $good, 404],
            [['campaignId' => self::FOREIGN_CAMPAIGN] + $good, 404],
        ] as [$body, $status]) {
            $this->assertSame($status, $this->statusOf(fn () => (new MarketingController)->scheduleFollowup($this->request('POST', $body))), json_encode($body));
        }
        $this->assertSame(0, DB::table('automated_followups')->count());
    }

    public function test_routing_optimize(): void
    {
        $service = new class extends RoutingService {
            public array $calls = [];
            public function optimizeRoute(array $coordinates) { $this->calls[] = $coordinates; return ['success' => true, 'duration' => 60]; }
        };
        $controller = new RoutingController($service);
        $response = $controller->optimize($this->request('POST', ['coordinates' => [[-111.85, 40.39], [-111.69, 40.23]]]));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['success' => true, 'duration' => 60], $response->getData(true));
        $this->assertSame([[[-111.85, 40.39], [-111.69, 40.23]]], $service->calls);
    }

    public function test_routing_optimize_validation_and_upstream_failure(): void
    {
        foreach ([null, [], [[0, 0]], [[0, 0], [0]], [[0, 0], ['a', 1]], [[0, 0], [200, 1]], ['a' => [0, 0], 'b' => [1, 1]], array_fill(0, 101, [0, 0])] as $coordinates) {
            $this->assertFalse(RoutingController::validCoordinates($coordinates), json_encode($coordinates));
            $this->assertSame(400, (new RoutingController)->optimize($this->request('POST', ['coordinates' => $coordinates]))->getStatusCode());
        }
        $this->assertTrue(RoutingController::validCoordinates([[0, 0], [1.5, -2]]));

        $failing = new class extends RoutingService {
            public function optimizeRoute(array $coordinates) { throw new \RuntimeException('OSRM down'); }
        };
        $response = (new RoutingController($failing))->optimize($this->request('POST', ['coordinates' => [[0, 0], [1, 1]]]));
        $this->assertSame(502, $response->getStatusCode());
        $this->assertStringNotContainsString('OSRM', $response->getContent());
    }
}
