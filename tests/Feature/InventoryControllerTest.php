<?php

namespace Tests\Feature;

use App\Domains\Dispatch\Controllers\InventoryController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

/**
 * Inventory, purchase orders and chemical logs. The chemical-name lookup uses PostgreSQL
 * ILIKE, which SQLite can't run, so these tests pass inventory_item_id when logging use.
 */
class InventoryControllerTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const OTHER = '10000000-0000-4000-8000-000000000099';
    private const ITEM = '80000000-0000-4000-8000-000000000001';
    private const JOB = '90000000-0000-4000-8000-000000000001';
    private const TECH = '70000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->canonicalTables('inventory_items', 'purchase_orders', 'chemical_application_logs', 'jobs', 'technicians');
        DB::table('inventory_items')->insert(['id' => self::ITEM, 'tenant_id' => self::TENANT, 'name' => 'Termidor SC', 'sku' => 'TRM', 'quantity' => 12, 'minimum_threshold' => 10]);
        DB::table('jobs')->insert([
            ['id' => self::JOB, 'tenant_id' => self::TENANT, 'customer_id' => 'c', 'property_id' => 'p'],
            ['id' => '90000000-0000-4000-8000-000000000099', 'tenant_id' => self::OTHER, 'customer_id' => 'c', 'property_id' => 'p'],
        ]);
        DB::table('technicians')->insert(['id' => self::TECH, 'user_id' => 'u1']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function request(string $method = 'GET', array $data = [], ?string $tenant = self::TENANT): Request
    {
        $request = Request::create('/api/v1/inventory', $method, $data);
        if ($tenant) {
            $request->attributes->set('tenant_id', $tenant);
            $request->setUserResolver(fn () => (object) ['tenant_id' => $tenant]);
        }
        return $request;
    }

    public function test_items_are_listed_and_created_for_the_callers_tenant(): void
    {
        $inventory = new InventoryController();
        $created = $inventory->createItem($this->request('POST', ['name' => 'Talstar', 'sku' => 'TAL', 'quantity' => 4, 'minimum_threshold' => 2]));
        $this->assertSame([201, self::TENANT], [$created->getStatusCode(), $created->getData(true)['tenant_id']]);
        $inventory->createItem($this->request('POST', ['name' => 'Other', 'sku' => 'O'], self::OTHER));

        $this->assertSame(['Termidor SC', 'Talstar'], array_column($inventory->getItems($this->request())->getData(true), 'name'));

        $this->expectException(ValidationException::class);
        $inventory->createItem($this->request('POST', ['sku' => 'no-name']));
    }

    public function test_purchase_orders_default_to_draft_and_received_orders_restock(): void
    {
        Carbon::setTestNow('2026-12-17 10:00:00');
        $inventory = new InventoryController();

        $draft = $inventory->createPurchaseOrder($this->request('POST', ['item_id' => self::ITEM, 'quantity' => 5]))->getData(true);
        $this->assertSame(['draft', '2026-12-24'], [$draft['status'], substr($draft['expected_delivery_date'], 0, 10)]);
        $this->assertSame(12, (int) DB::table('inventory_items')->value('quantity'));

        $inventory->createPurchaseOrder($this->request('POST', ['item_id' => self::ITEM, 'quantity' => 8, 'status' => 'Received', 'expected_delivery_date' => '2026-12-18']));
        $this->assertSame(20, (int) DB::table('inventory_items')->value('quantity'));

        $inventory->createPurchaseOrder($this->request('POST', ['item_id' => '80000000-0000-4000-8000-00000000dead', 'quantity' => 1, 'status' => 'delivered']));

        $orders = $inventory->getPurchaseOrders($this->request())->getData(true);
        $this->assertCount(3, $orders);
        $this->assertSame('Termidor SC', collect($orders)->firstWhere('quantity', 5)['item']['name']);
    }

    public function test_item_quantity_adjustments_are_tenant_scoped(): void
    {
        $inventory = new InventoryController();
        $this->assertSame(9, $inventory->updateItemQuantity($this->request('PATCH', ['quantityDelta' => -3]), self::ITEM)->getData(true)['quantity']);

        foreach ([[self::OTHER, 404], [null, 401]] as [$tenant, $status]) {
            try {
                $inventory->updateItemQuantity($this->request('PATCH', ['quantityDelta' => 1], $tenant), self::ITEM);
                $this->fail('Expected '.$status);
            } catch (HttpException $e) {
                $this->assertSame($status, $e->getStatusCode());
            }
        }
    }

    public function test_logging_a_chemical_deducts_stock_and_drafts_a_reorder_when_low(): void
    {
        $inventory = new InventoryController();
        $body = ['job_id' => self::JOB, 'technician_id' => self::TECH, 'chemical_name' => 'Termidor', 'quantity_used' => 2.6, 'unit' => 'oz',
            'inventory_item_id' => self::ITEM, 'target_pests' => ['termites'], 'epa_registration_no' => '7969-210'];

        $result = $inventory->recordChemicalApplication($this->request('POST', $body))->getData(true);

        $this->assertSame([true, true], [$result['inventory_updated'], $result['low_stock_warning']]);
        $this->assertSame(9, (int) DB::table('inventory_items')->value('quantity'));
        $this->assertSame([20, 'draft'], [$result['purchase_order_drafted']['quantity'], $result['purchase_order_drafted']['status']]);
        $this->assertSame(['Termidor SC', ['termites']], [$result['log']['inventory_item']['name'], $result['log']['target_pests']]);
    }

    public function test_logging_stock_above_threshold_or_an_unknown_item(): void
    {
        DB::table('inventory_items')->update(['quantity' => 100]);
        $inventory = new InventoryController();
        $body = ['job_id' => self::JOB, 'technician_id' => self::TECH, 'chemical_name' => 'Termidor', 'quantity_used' => 0.2, 'unit' => 'oz', 'inventory_item_id' => self::ITEM];
        $result = $inventory->recordChemicalApplication($this->request('POST', $body))->getData(true);
        $this->assertSame([true, false, null], [$result['inventory_updated'], $result['low_stock_warning'], $result['purchase_order_drafted']]);
        $this->assertSame(99, (int) DB::table('inventory_items')->value('quantity'), 'At least one unit is deducted');

        $unknown = $inventory->recordChemicalApplication($this->request('POST', ['inventory_item_id' => '80000000-0000-4000-8000-00000000dead'] + $body))->getData(true);
        $this->assertFalse($unknown['inventory_updated']);
        $this->assertSame('80000000-0000-4000-8000-00000000dead', $unknown['log']['inventory_item_id']);
    }

    public function test_chemical_logs_are_limited_to_jobs_in_the_callers_tenant(): void
    {
        DB::table('chemical_application_logs')->insert([
            ['id' => 'l1', 'job_id' => self::JOB, 'technician_id' => self::TECH, 'chemical_name' => 'A', 'quantity_used' => 1, 'unit' => 'oz', 'applied_at' => '2026-12-01 00:00:00'],
            ['id' => 'l2', 'job_id' => self::JOB, 'technician_id' => '70000000-0000-4000-8000-000000000002', 'chemical_name' => 'B', 'quantity_used' => 1, 'unit' => 'oz', 'applied_at' => '2026-12-02 00:00:00'],
            ['id' => 'l3', 'job_id' => '90000000-0000-4000-8000-000000000099', 'technician_id' => self::TECH, 'chemical_name' => 'C', 'quantity_used' => 1, 'unit' => 'oz', 'applied_at' => '2026-12-03 00:00:00'],
        ]);
        $inventory = new InventoryController();
        $this->assertSame(['l2', 'l1'], array_column($inventory->getChemicalLogs($this->request())->getData(true), 'id'));
        $this->assertSame(['l1'], array_column($inventory->getChemicalLogs($this->request('GET', ['jobId' => self::JOB, 'technicianId' => self::TECH]))->getData(true), 'id'));
    }

    public function test_epa_report_totals_by_product_and_registration(): void
    {
        DB::table('chemical_application_logs')->insert([
            ['id' => 'l1', 'job_id' => self::JOB, 'technician_id' => self::TECH, 'chemical_name' => 'Termidor', 'epa_registration_no' => '7969-210', 'quantity_used' => 1.5, 'unit' => 'oz', 'target_pests' => '["termites"," ants "]', 'applied_at' => '2026-12-01 00:00:00'],
            ['id' => 'l2', 'job_id' => self::JOB, 'technician_id' => self::TECH, 'chemical_name' => 'Termidor', 'epa_registration_no' => '7969-210', 'quantity_used' => 2, 'unit' => 'oz', 'target_pests' => '["ants"]', 'applied_at' => '2026-12-05 00:00:00'],
            ['id' => 'l3', 'job_id' => self::JOB, 'technician_id' => self::TECH, 'chemical_name' => 'Generic', 'epa_registration_no' => null, 'quantity_used' => 1, 'unit' => 'gal', 'target_pests' => null, 'applied_at' => '2026-11-01 00:00:00'],
        ]);
        $report = (new InventoryController())->getEpaComplianceReport($this->request('GET', ['start_date' => '2026-11-15', 'end_date' => '2026-12-31']))->getData(true);
        $this->assertSame(2, $report['total_applications']);
        $this->assertSame([['Termidor', '7969-210', 3.5, 2, ['ants', 'termites']]], array_map(fn ($s) => [$s['chemical_name'], $s['epa_registration_no'], $s['total_quantity'], $s['application_count'], $s['target_pests']], $report['summary']));

        $all = (new InventoryController())->getEpaComplianceReport($this->request())->getData(true);
        $this->assertSame('Pending / Unregistered', collect($all['summary'])->firstWhere('chemical_name', 'Generic')['epa_registration_no']);
    }
}
