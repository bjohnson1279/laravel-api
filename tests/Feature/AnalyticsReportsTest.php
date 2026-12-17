<?php

namespace Tests\Feature;

use App\Domains\Analytics\Controllers\AnalyticsController;
use App\Domains\Analytics\Controllers\PestRiskController;
use App\Domains\Analytics\Services\ClimateService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Analytics exports, labor costs, audit logs and the pest-risk model, on in-memory SQLite. */
class AnalyticsReportsTest extends TestCase
{
    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const PROPERTY = '60000000-0000-4000-8000-000000000006';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $t) { $t->string('id')->primary(); $t->string('tenant_id'); $t->string('email'); $t->string('role')->default('TECHNICIAN'); $t->string('password_hash')->default('x'); $t->timestamps(); });
        Schema::create('technicians', function (Blueprint $t) { $t->string('id')->primary(); $t->string('user_id'); $t->timestamps(); });
        Schema::create('customers', function (Blueprint $t) { $t->string('id')->primary(); $t->string('user_id')->nullable(); $t->string('name'); $t->timestamps(); });
        Schema::create('jobs', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id')->default(self::TENANT); $t->string('customer_id')->nullable(); $t->string('property_id')->nullable(); $t->string('technician_id')->nullable();
            $t->string('status')->nullable(); $t->integer('on_site_time_minutes')->nullable(); $t->integer('drive_time_minutes')->nullable(); $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) { $t->string('id')->primary(); $t->string('job_id')->nullable(); $t->string('status'); $t->decimal('total_amount', 10, 2); $t->timestamps(); });
        Schema::create('inventory_items', function (Blueprint $t) { $t->string('id')->primary(); $t->string('tenant_id')->default(self::TENANT); $t->string('name'); $t->string('sku')->default('S'); $t->timestamps(); });
        Schema::create('chemical_application_logs', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('job_id'); $t->string('inventory_item_id')->nullable(); $t->string('chemical_name')->nullable(); $t->decimal('quantity_used', 10, 2)->default(0);
            $t->string('unit')->default('oz'); $t->text('target_pests')->nullable(); $t->timestamp('applied_at')->nullable();
        });
        Schema::create('customer_health_scores', function (Blueprint $t) { $t->string('id')->primary(); $t->string('customer_id'); $t->integer('score'); $t->string('risk_level'); $t->text('factors')->nullable(); $t->timestamp('calculated_at')->nullable(); $t->timestamps(); });
        Schema::create('territories', function (Blueprint $t) { $t->string('id')->primary(); $t->string('tenant_id')->default(self::TENANT); $t->string('name'); $t->boolean('is_active')->default(true); $t->decimal('quota_target', 10, 2)->nullable(); $t->text('polygon_coordinates')->nullable(); $t->timestamps(); });
        Schema::create('properties', function (Blueprint $t) { $t->string('id')->primary(); $t->string('customer_id')->nullable(); $t->string('address'); $t->decimal('lat', 10, 7)->nullable(); $t->decimal('lng', 10, 7)->nullable(); $t->timestamps(); });
        Schema::create('property_pest_risk_scores', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('property_id'); $t->integer('overall_risk_score'); $t->string('risk_level'); $t->string('primary_target_pest');
            $t->decimal('resurgence_probability', 5, 2); $t->integer('days_to_projected_resurgence'); $t->decimal('weather_risk_factor', 5, 2); $t->decimal('chemical_decay_factor', 5, 2);
            $t->string('seasonal_vector'); $t->text('recommended_treatment'); $t->text('upsell_recommendation'); $t->timestamp('calculated_at')->nullable(); $t->timestamps();
        });
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seedJobs(): void
    {
        DB::table('users')->insert([['id' => 'u1', 'tenant_id' => self::TENANT, 'email' => 'ana@example.com'], ['id' => 'u2', 'tenant_id' => self::TENANT, 'email' => 'ben@example.com']]);
        DB::table('technicians')->insert([['id' => 't1', 'user_id' => 'u1'], ['id' => 't2', 'user_id' => 'u2'], ['id' => 't-orphan', 'user_id' => 'missing']]);
        DB::table('customers')->insert(['id' => 'c1', 'name' => 'Acme Homes']);
        DB::table('jobs')->insert([
            ['id' => 'j1', 'customer_id' => 'c1', 'technician_id' => 't1', 'status' => 'completed', 'on_site_time_minutes' => 30, 'drive_time_minutes' => 10],
            ['id' => 'j2', 'customer_id' => 'c1', 'technician_id' => 't1', 'status' => 'completed', 'on_site_time_minutes' => 45, 'drive_time_minutes' => null],
            ['id' => 'j3', 'customer_id' => 'c1', 'technician_id' => 't2', 'status' => 'completed', 'on_site_time_minutes' => 20, 'drive_time_minutes' => 5],
            ['id' => 'j4', 'customer_id' => 'c1', 'technician_id' => 't2', 'status' => 'scheduled', 'on_site_time_minutes' => 99, 'drive_time_minutes' => 99],
            ['id' => 'j5', 'customer_id' => 'c1', 'technician_id' => 't-orphan', 'status' => 'completed', 'on_site_time_minutes' => 99, 'drive_time_minutes' => 1],
            ['id' => 'j6', 'customer_id' => 'c1', 'technician_id' => null, 'status' => 'completed', 'on_site_time_minutes' => 99, 'drive_time_minutes' => 1],
        ]);
    }

    private function export(string $type, string $format = 'csv')
    {
        return (new AnalyticsController())->exportReport(Request::create('/api/v1/analytics/reports/export', 'GET', ['type' => $type, 'format' => $format]));
    }

    private static function csv(string $body): array
    {
        return array_map('str_getcsv', array_filter(explode("\n", trim($body))));
    }

    public function test_labor_costs_sum_completed_minutes_per_technician(): void
    {
        $this->seedJobs();
        $rows = (new AnalyticsController())->laborCosts(Request::create('/'))->getData(true);
        $this->assertSame([
            ['technician' => 'ana@example.com', 'totalOnSiteMinutes' => 75, 'totalDriveMinutes' => 10, 'jobsCount' => 2],
            ['technician' => 'ben@example.com', 'totalOnSiteMinutes' => 20, 'totalDriveMinutes' => 5, 'jobsCount' => 1],
        ], $rows);
    }

    public function test_productivity_export_counts_completed_jobs(): void
    {
        $this->seedJobs();
        $response = $this->export('productivity');
        $this->assertSame('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('productivity-report.csv', $response->headers->get('Content-Disposition'));
        $this->assertSame([['Technician', 'Completed', 'TotalOnSiteMinutes'], ['ana@example.com', '2', '75'], ['ben@example.com', '1', '20']], self::csv($response->getContent()));
    }

    public function test_revenue_export_lists_invoice_totals_and_customers(): void
    {
        $this->seedJobs();
        DB::table('invoices')->insert([['id' => 'inv1', 'job_id' => 'j1', 'status' => 'paid', 'total_amount' => 125.50], ['id' => 'inv2', 'job_id' => null, 'status' => 'draft', 'total_amount' => 10]]);
        $this->assertSame([['InvoiceID', 'Status', 'Customer', 'Amount'], ['inv1', 'paid', 'Acme Homes', '125.5'], ['inv2', 'draft', 'Unknown', '10']], self::csv($this->export('revenue')->getContent()));
    }

    public function test_chemicals_export_prefers_the_inventory_name(): void
    {
        $this->seedJobs();
        DB::table('inventory_items')->insert(['id' => 'i1', 'name' => 'Termidor SC']);
        DB::table('chemical_application_logs')->insert([
            ['id' => 'l1', 'job_id' => 'j1', 'inventory_item_id' => 'i1', 'chemical_name' => 'ignored', 'quantity_used' => 2.5, 'unit' => 'oz'],
            ['id' => 'l2', 'job_id' => 'missing', 'inventory_item_id' => null, 'chemical_name' => 'Talstar', 'quantity_used' => 1, 'unit' => 'gal'],
        ]);
        $this->assertSame([['Chemical', 'Quantity', 'Unit', 'Customer'], ['Termidor SC', '2.5', 'oz', 'Acme Homes'], ['Talstar', '1', 'gal', 'Unknown']], self::csv($this->export('chemicals')->getContent()));
    }

    public function test_churn_and_territory_exports(): void
    {
        DB::table('customer_health_scores')->insert(['id' => 'h1', 'customer_id' => 'c1', 'score' => 42, 'risk_level' => 'HIGH', 'calculated_at' => '2026-12-01 00:00:00']);
        DB::table('territories')->insert([['id' => 'tr1', 'name' => 'North', 'is_active' => true, 'quota_target' => 5000], ['id' => 'tr2', 'name' => 'South', 'is_active' => false, 'quota_target' => null]]);
        $this->assertSame(['c1', '42.00', 'HIGH'], array_slice(self::csv($this->export('churn')->getContent())[1], 0, 3));
        $this->assertSame([['Territory', 'Active', 'QuotaTarget'], ['North', '1', '5000.00'], ['South', '', '0']], self::csv($this->export('territory')->getContent()));
    }

    public function test_empty_reports_say_so_and_pdf_renders(): void
    {
        $this->assertSame([['Message'], ['No data available for this report type.']], self::csv($this->export('revenue')->getContent()));
        $pdf = $this->export('churn', 'pdf');
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_unknown_type_or_format_is_400(): void
    {
        $this->assertSame(400, $this->export('payroll')->getStatusCode());
        $this->assertSame(400, $this->export('revenue', 'xlsx')->getStatusCode());
    }

    public function test_dashboard_maps_sql_permission_errors(): void
    {
        putenv('JWT_SECRET=analytics-test-secret');
        try {
            $enc = fn ($v) => rtrim(strtr(base64_encode(json_encode($v)), '+/', '-_'), '=');
            $data = $enc(['alg' => 'HS256']).'.'.$enc(['id' => '20000000-0000-4000-8000-000000000002', 'tenantId' => self::TENANT, 'exp' => time() + 60]);
            $jwt = $data.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256', $data, 'analytics-test-secret', true)), '+/', '-_'), '=');
            $error = fn ($code) => tap(new QueryException('pgsql', 'SELECT dashboard_summary()', [], new \PDOException('x')), fn ($e) => $e->errorInfo = [$code]);
            DB::shouldReceive('selectOne')->andThrowExceptions([$error('P0403'), $error('XX000')]);
            $request = Request::create('/', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt]);
            $this->assertSame(403, (new AnalyticsController())->dashboard($request)->getStatusCode());
            $this->assertSame(500, (new AnalyticsController())->dashboard($request)->getStatusCode());
        } finally {
            putenv('JWT_SECRET');
        }
    }

    public function test_audit_logs_filter_and_normalize_rows(): void
    {
        $captured = [];
        DB::shouldReceive('select')->once()->andReturnUsing(function ($sql, $bindings) use (&$captured) {
            $captured = [$sql, $bindings];
            return [
                (object) ['id' => 'a1', 'tenant_id' => self::TENANT, 'action' => 'UPDATE', 'entity_type' => 'Job', 'new_values' => '{"status":"done"}', 'created_at' => '2026-12-01'],
                (object) ['id' => 'a2', 'tenant_id' => self::TENANT, 'action' => 'DELETE', 'new_values' => 'not json'],
            ];
        });
        $request = Request::create('/', 'GET', ['entityType' => 'job', 'entityId' => self::PROPERTY, 'limit' => 999]);
        $request->attributes->set('tenant_id', self::TENANT);
        $rows = (new AnalyticsController())->auditLogs($request)->getData(true);

        $this->assertStringContainsString('LOWER(entity_type) = LOWER(?) AND entity_id = ?', $captured[0]);
        $this->assertSame([self::TENANT, 'job', self::PROPERTY, 200], $captured[1]);
        $this->assertSame(['status' => 'done'], $rows[0]['newValues']);
        $this->assertSame([], $rows[1]['newValues']);
        $this->assertNull($rows[1]['entityType']);
    }

    public function test_audit_logs_require_a_tenant_and_a_uuid_entity_id(): void
    {
        $this->assertSame(401, (new AnalyticsController())->auditLogs(Request::create('/'))->getStatusCode());
        $request = Request::create('/', 'GET', ['entityId' => 'nope', 'limit' => 0]);
        $request->setUserResolver(fn () => (object) ['tenant_id' => self::TENANT]);
        $this->assertSame(400, (new AnalyticsController())->auditLogs($request)->getStatusCode());
    }

    // ---- Climate service ----

    public static function weatherCodes(): array
    {
        return [[0, 'Clear Sky'], [1, 'Mainly Clear'], [2, 'Partly Cloudy'], [3, 'Overcast'], [45, 'Fog / Deposition Fog'], [53, 'Drizzle'], [63, 'Rain (Sustained)'],
            [75, 'Snow / Freezing Precipitation'], [81, 'Rain Showers'], [96, 'Thunderstorm'], [30, 'Ambient Weather']];
    }

    #[DataProvider('weatherCodes')]
    public function test_weather_codes_have_descriptions(int $code, string $text): void
    {
        $this->assertSame($text, ClimateService::getWeatherDescription($code));
    }

    public function test_pest_impact_notes_each_threshold(): void
    {
        $hot = ClimateService::evaluatePestImpact(90, 80, 0.5, 20);
        foreach (['Excessive heat', 'High relative humidity', 'Recent precipitation', 'High winds'] as $note) $this->assertStringContainsString($note, $hot);
        $this->assertStringContainsString('Low ambient temperature', ClimateService::evaluatePestImpact(40, 30, 0, 0));
        $this->assertStringContainsString('Low humidity', ClimateService::evaluatePestImpact(40, 30, 0, 0));
        $this->assertStringStartsWith('Optimal temperature', ClimateService::evaluatePestImpact(70, 50, 0, 0));
    }

    public function test_climate_comes_from_open_meteo_then_the_cache(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 88, 'relative_humidity_2m' => 75, 'precipitation' => 0.3, 'wind_speed_10m' => 4, 'weather_code' => 61]])]);
        $first = ClimateService::getClimateData(40.12345, -111.6789);
        $this->assertSame(['open-meteo', false, 88.0, 'Rain (Sustained)', 40.123], [$first['source'], $first['cached'], $first['temperature'], $first['conditionSummary'], $first['latitude']]);
        $this->assertTrue(ClimateService::getClimateData(40.12345, -111.6789)['cached']);
        Http::assertSentCount(1);
    }

    public static function fallbackMonths(): array
    {
        return ['summer' => ['2026-07-15', 86.0], 'winter' => ['2026-01-15', 42.0], 'spring' => ['2026-04-15', 72.0]];
    }

    #[DataProvider('fallbackMonths')]
    public function test_climate_falls_back_when_the_api_fails(string $date, float $temp): void
    {
        Carbon::setTestNow($date);
        Http::fake(['*' => Http::response('down', 503)]);
        $climate = ClimateService::getClimateData(1, 2);
        $this->assertSame('offline-ambient-fallback', $climate['source']);
        $fallback = ClimateService::getFallbackClimate(1, 2);
        $this->assertSame((int) date('n') >= 6 && (int) date('n') <= 8 ? 86.0 : ((int) date('n') === 12 || (int) date('n') <= 2 ? 42.0 : 72.0), $fallback['temperature']);
    }

    public function test_climate_falls_back_when_the_request_throws(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
        $this->assertSame('offline-ambient-fallback', ClimateService::getClimateData(1, 2)['source']);
    }

    // ---- Pest risk ----

    private function climate(float $temp, float $humidity, float $rain = 0): void
    {
        Http::fake(['*' => Http::response(['current' => ['temperature_2m' => $temp, 'relative_humidity_2m' => $humidity, 'precipitation' => $rain, 'wind_speed_10m' => 3, 'weather_code' => 0]])]);
    }

    private function treatment(int $daysAgo, ?string $pest, ?string $chemical = 'Termidor'): void
    {
        DB::table('jobs')->insert(['id' => 'pj'.$daysAgo, 'property_id' => self::PROPERTY, 'status' => 'completed']);
        DB::table('chemical_application_logs')->insert(['id' => 'pl'.$daysAgo, 'job_id' => 'pj'.$daysAgo, 'chemical_name' => $chemical,
            'target_pests' => $pest === null ? null : json_encode([$pest]), 'applied_at' => Carbon::now()->subDays($daysAgo)->toDateTimeString()]);
    }

    public static function pestScenarios(): array
    {
        // month, days since treatment, pest, temp, humidity, rain => days, decay, pest name, level
        return [
            'fresh termite spring humid' => ['2026-04-10', 10, 'termite', 70, 80, 0, 10, 0.35, 'Subterranean Termites', 'LOW'],
            'roaches summer heat' => ['2026-07-10', 40, 'cockroach', 90, 50, 0, 40, 0.70, 'German Cockroaches', 'MEDIUM'],
            'rodents fall cold rain' => ['2026-10-10', 60, 'mouse', 45, 30, 0.4, 60, 1.50, 'Rodents (Mice/Rats)', 'HIGH'],
            'wasps winter old' => ['2026-12-10', 80, 'hornet', 60, 50, 0, 80, 1.55, 'Paper Wasps', 'LOW'],
            'unknown pest' => ['2026-05-10', 30, 'ants', 60, 50, 0, 30, 0.70, 'ants', 'LOW'],
        ];
    }

    #[DataProvider('pestScenarios')]
    public function test_property_risk_combines_treatment_age_pest_and_climate(string $today, int $daysAgo, string $pest, float $temp, float $humidity, float $rain, int $days, float $decay, string $pestName, string $level): void
    {
        Carbon::setTestNow($today.' 12:00:00');
        DB::table('properties')->insert(['id' => self::PROPERTY, 'address' => '1 Main St', 'lat' => 40.3, 'lng' => -111.7]);
        $this->treatment($daysAgo, $pest);
        $this->climate($temp, $humidity, $rain);

        $risk = (new PestRiskController())->getPropertyRisk(Request::create('/', 'GET', [], [], [], ['HTTP_X_TENANT_ID' => self::TENANT]), self::PROPERTY)->getData(true);

        $this->assertSame($days, $risk['factors']['daysSinceLastTreatment']);
        $this->assertEqualsWithDelta($decay, $risk['chemicalDecayFactor'], 0.01);
        $this->assertSame($pestName, $risk['primaryTargetPest']);
        $this->assertSame($level, $risk['riskLevel']);
        $this->assertGreaterThanOrEqual(15, $risk['overallRiskScore']);
        $this->assertLessThanOrEqual(98, $risk['overallRiskScore']);
        $this->assertSame(self::TENANT, DB::table('property_pest_risk_scores')->sole()->tenant_id);
    }

    public function test_untreated_property_is_high_risk_and_gets_the_default_tenant(): void
    {
        Carbon::setTestNow('2026-08-01 12:00:00');
        DB::table('properties')->insert(['id' => self::PROPERTY, 'address' => '2 Elm St', 'lat' => null, 'lng' => null]);
        $this->climate(95, 85, 0.5);
        $risk = (new PestRiskController())->calculatePropertyRisk(self::PROPERTY);
        $this->assertSame([90, 'None logged (unprotected)', 'CRITICAL'], [$risk['factors']['daysSinceLastTreatment'], $risk['factors']['lastChemicalUsed'], $risk['riskLevel']]);
        $this->assertStringContainsString('Immediate Exterior Perimeter', $risk['recommendedTreatment']);
        $this->assertSame([39.7817, -89.6501], [$risk['lat'], $risk['lng']]);
        $this->assertSame('3fa85f64-5717-4562-b3fc-2c963f66afa6', DB::table('property_pest_risk_scores')->sole()->tenant_id);
    }

    public function test_missing_property_is_404(): void
    {
        $this->expectException(HttpException::class);
        (new PestRiskController())->calculatePropertyRisk('missing');
    }

    public function test_heatmap_reuses_stored_scores_and_scores_new_properties(): void
    {
        Carbon::setTestNow('2026-12-17 12:00:00');
        $this->climate(60, 50);
        DB::table('properties')->insert([['id' => 'p-scored', 'address' => 'A', 'lat' => null, 'lng' => null], ['id' => 'p-new', 'address' => 'B', 'lat' => 40.1, 'lng' => -111.1]]);
        DB::table('property_pest_risk_scores')->insert(['id' => 's1', 'tenant_id' => self::TENANT, 'property_id' => 'p-scored', 'overall_risk_score' => 77, 'risk_level' => 'HIGH',
            'primary_target_pest' => 'Rodents', 'resurgence_probability' => 72.4, 'days_to_projected_resurgence' => 12, 'weather_risk_factor' => 1, 'chemical_decay_factor' => 1,
            'seasonal_vector' => 'WINTER_DORMANCY', 'recommended_treatment' => 'r', 'upsell_recommendation' => 'u', 'calculated_at' => '2026-12-01']);

        $result = (new PestRiskController())->recalculate(Request::create('/', 'POST'))->getData(true);

        $this->assertSame(2, $result['count']);
        $byId = array_column($result['records'], null, 'propertyId');
        $this->assertSame([77, 39.7817, 72.4], [$byId['p-scored']['overallRiskScore'], $byId['p-scored']['lat'], $byId['p-scored']['resurgenceProbability']]);
        $this->assertSame(40.1, $byId['p-new']['lat']);
        $this->assertSame(2, DB::table('property_pest_risk_scores')->count());
    }

    public function test_climate_endpoint_uses_query_coordinates(): void
    {
        $this->climate(70, 50);
        $this->assertSame(12.5, (new PestRiskController())->getClimate(Request::create('/', 'GET', ['lat' => 12.5, 'lng' => 3]))->getData(true)['latitude']);
        $this->assertSame(39.782, (new PestRiskController())->getClimate(Request::create('/'))->getData(true)['latitude']);
    }
}
