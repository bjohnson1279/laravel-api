<?php

namespace Tests\Feature;

use App\Domains\Sales\Controllers\TerritoryController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

class TerritoryControllerTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const OTHER = '10000000-0000-4000-8000-000000000099';
    private const REP = '20000000-0000-4000-8000-000000000002';
    private const NORTH = 'a0000000-0000-4000-8000-000000000001';
    private const SOUTH = 'a0000000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->canonicalTables('users', 'territories', 'canvass_pins', 'do_not_knock_records');
        DB::table('users')->insert(['id' => self::REP, 'tenant_id' => self::TENANT, 'email' => 'rep@example.com', 'password_hash' => 'x', 'role' => 'DOOR_TO_DOOR_SALES']);
        DB::table('territories')->insert([
            ['id' => self::NORTH, 'tenant_id' => self::TENANT, 'name' => 'North', 'assigned_rep_id' => self::REP, 'polygon_coordinates' => '[[0,0],[0,1],[1,1]]', 'quota_target' => 4, 'created_at' => '2026-12-02'],
            ['id' => self::SOUTH, 'tenant_id' => self::TENANT, 'name' => 'South', 'assigned_rep_id' => null, 'polygon_coordinates' => '[]', 'quota_target' => 0, 'created_at' => '2026-12-01'],
            ['id' => 'a0000000-0000-4000-8000-000000000003', 'tenant_id' => self::OTHER, 'name' => 'Elsewhere', 'assigned_rep_id' => null, 'polygon_coordinates' => '[]', 'quota_target' => 0, 'created_at' => '2026-12-03'],
        ]);
        $pin = fn ($id, $status, $dnk = false) => ['id' => $id, 'tenant_id' => self::TENANT, 'territory_id' => self::NORTH, 'sales_rep_id' => self::REP, 'address' => "$id Main", 'lat' => 1, 'lng' => 1, 'status' => $status, 'is_do_not_knock' => $dnk];
        DB::table('canvass_pins')->insert([$pin('p1', 'SOLD'), $pin('p2', 'PITCHED'), $pin('p3', 'PITCHED'), $pin('p4', 'NOT_HOME', true), $pin('p5', 'NOT_INTERESTED')]);
        DB::table('do_not_knock_records')->insert(['id' => 'd1', 'tenant_id' => self::TENANT, 'territory_id' => self::NORTH, 'address' => '9 Elm', 'reason' => 'HOA', 'created_at' => '2026-12-01']);
    }

    private function request(string $method = 'GET', array $data = [], string $tenant = self::TENANT): Request
    {
        $request = Request::create('/api/v1/sales/territories', $method, $data);
        $request->setUserResolver(fn () => (object) ['tenant_id' => $tenant]);
        return $request;
    }

    public function test_index_lists_the_tenants_territories_with_canvass_stats(): void
    {
        $list = (new TerritoryController())->index($this->request())->getData(true);
        $this->assertSame(['North', 'South'], array_column($list, 'name'));
        $this->assertSame(['totalPins' => 5, 'pitched' => 2, 'sold' => 1, 'notHome' => 1, 'notInterested' => 1, 'dnkCount' => 2, 'conversionRate' => 50, 'penetrationRate' => 20], $list[0]['stats']);
        $this->assertSame([0, 0], [$list[1]['stats']['conversionRate'], $list[1]['stats']['penetrationRate']]);
    }

    public function test_show_and_analytics(): void
    {
        $territories = new TerritoryController();
        $this->assertSame('rep@example.com', $territories->show(self::NORTH)->getData(true)['canvass_pins'][0]['sales_rep']['email']);
        $this->assertSame(404, $territories->show('missing')->getStatusCode());

        $north = $territories->getAnalytics(self::NORTH)->getData(true);
        $this->assertSame([4, 1, 25, 5, 2, 1, 1, 1, 20], [(int) $north['quotaTarget'], $north['dealsClosed'], $north['quotaAttainmentPercent'], $north['totalDoorsKnocked'],
            $north['leadsPitched'], $north['notHomeCount'], $north['notInterestedCount'], $north['doNotKnockCount'], (int) $north['penetrationRate']]);
        $this->assertSame(['id' => self::REP, 'email' => 'rep@example.com'], $north['assignedRep']);

        $south = $territories->getAnalytics(self::SOUTH)->getData(true);
        $this->assertSame([null, 100, 0], [$south['assignedRep'], $south['quotaAttainmentPercent'], $south['penetrationRate']]);
        $this->assertSame(404, $territories->getAnalytics('missing')->getStatusCode());
    }

    public function test_store_update_and_destroy(): void
    {
        $territories = new TerritoryController();
        $created = $territories->store($this->request('POST', ['name' => 'East', 'polygon_coordinates' => [[0, 0], [1, 0], [1, 1]], 'assigned_rep_id' => self::REP]));
        $east = $created->getData(true);
        $this->assertSame([201, '#3b82f6', true, self::TENANT, 'rep@example.com'], [$created->getStatusCode(), $east['color'], $east['is_active'], $east['tenant_id'], $east['assigned_rep']['email']]);

        $updated = $territories->update($this->request('PATCH', ['name' => 'East Side', 'is_active' => false]), $east['id'])->getData(true);
        $this->assertSame(['East Side', false], [$updated['name'], $updated['is_active']]);
        $this->assertSame(404, $territories->update($this->request('PATCH', ['name' => 'x']), 'missing')->getStatusCode());

        $this->assertTrue($territories->destroy($east['id'])->getData(true)['success']);
        $this->assertSame(404, $territories->destroy($east['id'])->getStatusCode());

        $this->expectException(ValidationException::class);
        $territories->store($this->request('POST', ['name' => 'No polygon']));
    }

    public function test_do_not_knock_records(): void
    {
        $territories = new TerritoryController();
        $created = $territories->storeDoNotKnock($this->request('POST', ['address' => '10 Oak', 'territory_id' => self::SOUTH]));
        $this->assertSame([201, 'Customer Request'], [$created->getStatusCode(), $created->getData(true)['reason']]);
        $territories->storeDoNotKnock($this->request('POST', ['address' => '11 Oak', 'reason' => 'Ordinance'], self::OTHER));

        $list = $territories->getDoNotKnock($this->request())->getData(true);
        $this->assertEqualsCanonicalizing(['9 Elm', '10 Oak'], array_column($list, 'address'));
        $this->assertSame('North', collect($list)->firstWhere('address', '9 Elm')['territory']['name']);

        $this->assertTrue($territories->destroyDoNotKnock('d1')->getData(true)['success']);
        $this->assertSame(404, $territories->destroyDoNotKnock('d1')->getStatusCode());
    }
}
