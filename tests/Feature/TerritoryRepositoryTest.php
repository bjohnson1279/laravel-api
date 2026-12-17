<?php

namespace Tests\Feature;

use App\Application\Sales\GetTerritoriesUseCase;
use App\Domain\Billing\ValueObjects\Money;
use App\Domain\Sales\Entities\Territory;
use App\Domain\Sales\ValueObjects\TerritoryPolygon;
use App\Infrastructure\Sales\EloquentTerritoryRepository;
use Illuminate\Support\Facades\DB;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

/** EloquentTerritoryRepository round trips and GetTerritoriesUseCase canvassing stats. */
class TerritoryRepositoryTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const REP = '20000000-0000-4000-8000-000000000001';
    private const NORTH = '30000000-0000-4000-8000-000000000001';
    private const SOUTH = '30000000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->canonicalTables('territories', 'canvass_pins', 'do_not_knock_records', 'users');
        DB::table('users')->insert(['id' => self::REP, 'tenant_id' => self::TENANT, 'email' => 'rep@example.com', 'role' => 'DOOR_TO_DOOR_SALES', 'password_hash' => 'x']);
    }

    private function territory(string $id, string $name, string $tenant = self::TENANT): Territory
    {
        return new Territory($id, $tenant, $name, new TerritoryPolygon([[40.39, -111.85], [40.40, -111.80], [40.35, -111.82]]),
            description: 'Lehi blocks', assignedRepId: self::REP, color: '#3366ff', quotaTarget: Money::fromDollars(1000));
    }

    public function test_save_find_and_update_round_trip(): void
    {
        $repo = new EloquentTerritoryRepository();
        $repo->save($this->territory(self::NORTH, 'North Lehi'));

        $found = $repo->findById(self::NORTH, self::TENANT);
        $this->assertSame(['North Lehi', 'Lehi blocks', self::REP, '#3366ff', 1000.0, true],
            [$found->getName(), $found->getDescription(), $found->getAssignedRepId(), $found->getColor(), $found->getQuotaTarget()->toDollars(), $found->isActive()]);
        $this->assertSame(40.39, $found->getPolygon()->coordinates[0]->lat);

        $found->updateName('North Lehi 2');
        $found->deactivate();
        $repo->save($found);
        $this->assertSame(1, DB::table('territories')->count());
        $this->assertFalse($repo->findById(self::NORTH)->isActive());

        $this->assertNull($repo->findById(self::NORTH, '10000000-0000-4000-8000-000000000002'));
        $this->assertNull($repo->findById('30000000-0000-4000-8000-00000000dead'));
    }

    public function test_find_all_filters_by_tenant_and_tolerates_empty_polygons(): void
    {
        $repo = new EloquentTerritoryRepository();
        $repo->save($this->territory(self::NORTH, 'North'));
        $repo->save($this->territory(self::SOUTH, 'Elsewhere', '10000000-0000-4000-8000-000000000002'));
        DB::table('territories')->insert(['id' => '30000000-0000-4000-8000-000000000003', 'tenant_id' => self::TENANT, 'name' => 'Legacy', 'polygon_coordinates' => '[]']);

        $this->assertCount(3, $repo->findAll());
        $mine = $repo->findAll(self::TENANT);
        $this->assertEqualsCanonicalizing(['North', 'Legacy'], array_map(fn ($t) => $t->getName(), $mine));
        $legacy = array_values(array_filter($mine, fn ($t) => $t->getName() === 'Legacy'))[0];
        $this->assertCount(3, $legacy->getPolygon()->coordinates, 'An empty polygon maps to a placeholder triangle');
    }

    public function test_use_case_summarises_canvassing_per_territory(): void
    {
        (new EloquentTerritoryRepository())->save($this->territory(self::NORTH, 'North'));
        $pin = fn (string $n, string $status, bool $dnk = false) => ['id' => "40000000-0000-4000-8000-00000000000$n", 'tenant_id' => self::TENANT, 'territory_id' => self::NORTH,
            'sales_rep_id' => self::REP, 'address' => "$n Main", 'lat' => 40.39, 'lng' => -111.85, 'status' => $status, 'is_do_not_knock' => $dnk];
        DB::table('canvass_pins')->insert([$pin('1', 'SOLD'), $pin('2', 'pitched'), $pin('3', 'NOT_HOME'), $pin('4', 'NOT_INTERESTED', true)]);
        DB::table('do_not_knock_records')->insert(['id' => '50000000-0000-4000-8000-000000000001', 'tenant_id' => self::TENANT, 'territory_id' => self::NORTH, 'address' => '9 Main', 'lat' => 40.39, 'lng' => -111.85]);

        $all = (new GetTerritoriesUseCase())->execute(self::TENANT);
        $this->assertCount(1, $all);
        $north = $all[0];
        $this->assertSame(['North', 'rep@example.com', 1000.0, true], [$north['name'], $north['assignedRep']['email'], $north['quotaTarget'], $north['isActive']]);
        $this->assertSame([4, 1, 1, 1, 1, 2], [$north['stats']['totalPins'], $north['stats']['pitched'], $north['stats']['sold'], $north['stats']['notHome'], $north['stats']['notInterested'], $north['stats']['dnkCount']]);
        $this->assertSame([], (new GetTerritoriesUseCase())->execute('10000000-0000-4000-8000-000000000002'));
        $this->assertCount(1, (new GetTerritoriesUseCase())->execute());
    }
}
