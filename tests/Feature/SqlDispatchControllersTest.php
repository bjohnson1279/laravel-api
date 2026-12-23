<?php

namespace Tests\Feature;

use App\Domains\CRM\Controllers\CallbackController;
use App\Domains\CRM\Controllers\CatalogController;
use App\Domains\CRM\Controllers\CommercialController;
use App\Domains\CRM\Controllers\DeviceController;
use App\Domains\CRM\Controllers\InspectionController;
use App\Domains\CRM\Controllers\InventoryScanController;
use App\Domains\CRM\Controllers\Phase9Controller;
use App\Domains\CRM\Controllers\PricingController;
use App\Domains\CRM\Controllers\PlaybookController;
use App\Domains\CRM\Controllers\ProfitabilityController;
use App\Domains\CRM\Controllers\RecurringController;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The CRM feature controllers are thin transports: verify the caller's JWT, map
 * METHOD + path to an action, and hand it to one PL/pgSQL *_api() function. Business
 * rules are covered by tests/*.integration.mjs in the parent repo; this covers routing,
 * identity, size limits and how SQL errors become HTTP statuses.
 */
class SqlDispatchControllersTest extends TestCase
{
    private const SECRET = 'sql-dispatch-test-secret';
    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const ACTOR = '20000000-0000-4000-8000-000000000002';
    private const ID = '30000000-0000-4000-8000-000000000003';
    private const ID2 = '40000000-0000-4000-8000-000000000004';

    /** @var array<int, array{0: string, 1: array}> */
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        putenv('JWT_SECRET='.self::SECRET);
    }

    protected function tearDown(): void
    {
        putenv('JWT_SECRET');
        parent::tearDown();
    }

    private mixed $answer = null;

    private function fake(mixed $answer = null): void
    {
        $this->answer = $answer;
        DB::shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());
        DB::shouldReceive('selectOne')->andReturnUsing(function ($sql, $bindings) {
            $this->queries[] = [$sql, $bindings];
            if ($this->answer instanceof \Throwable) {
                throw $this->answer;
            }
            return (object) ['result' => json_encode($this->answer ?? ['ok' => true])];
        });
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function token(array $claims = [], array $header = ['alg' => 'HS256'], string $secret = self::SECRET): string
    {
        $claims += ['id' => self::ACTOR, 'tenantId' => self::TENANT, 'exp' => time() + 60];
        $value = self::encode(json_encode($header)).'.'.self::encode(json_encode($claims));
        return $value.'.'.self::encode(hash_hmac('sha256', $value, $secret, true));
    }

    private function request(string $method, array $body = [], ?string $token = null, ?string $raw = null): Request
    {
        $request = $method === 'GET'
            ? Request::create('/api/v1/x', 'GET', $body)
            : Request::create('/api/v1/x', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], $raw ?? json_encode((object) $body));
        $request->headers->set('Authorization', 'Bearer '.($token ?? self::token()));
        return $request;
    }

    /** Calls "Class" (handle) or "Class@method" for controllers with one action per route group. */
    private function invoke(string $controller, Request $request, string $path): mixed
    {
        [$class, $method] = explode('@', $controller) + [1 => 'handle'];
        return (new $class())->$method($request, $path);
    }

    private function httpStatus(callable $call): int
    {
        try {
            $call();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        $this->fail('Expected an HTTP exception');
    }

    private function queryError(string $code, string $message = 'ERROR:  sensitive internal detail'): QueryException
    {
        $e = new QueryException('pgsql', 'SELECT x_api(...)', [], new \PDOException($message));
        $e->errorInfo = [$code, 7, $message];
        return $e;
    }

    public static function routes(): array
    {
        $id = self::ID;
        $id2 = self::ID2;
        return [
            // controller, sql function, method, path, action, ids added to the body
            [RecurringController::class, 'recurring_api', 'GET', '', 'list', []],
            [RecurringController::class, 'recurring_api', 'GET', 'settings', 'settings_read', []],
            [RecurringController::class, 'recurring_api', 'POST', 'settings', 'settings', []],
            [RecurringController::class, 'recurring_api', 'POST', 'assess', 'assess', []],
            [RecurringController::class, 'recurring_api', 'GET', '/reconcile-summary/', 'reconcile_summary', []],
            [RecurringController::class, 'recurring_api', 'GET', $id, 'get', ['id' => $id]],
            [RecurringController::class, 'recurring_api', 'POST', "$id/resolve", 'resolve', ['id' => $id]],
            [RecurringController::class, 'recurring_api', 'POST', "$id/generate_missing_job", 'generate_missing_job', ['id' => $id]],

            [CatalogController::class, 'catalog_api', 'GET', '', 'list', []],
            [CatalogController::class, 'catalog_api', 'POST', '', 'create', []],
            [CatalogController::class, 'catalog_api', 'GET', 'settings', 'settings', []],
            [CatalogController::class, 'catalog_api', 'POST', 'settings', 'settings', []],
            [CatalogController::class, 'catalog_api', 'GET', 'options', 'options', []],
            [CatalogController::class, 'catalog_api', 'GET', 'compliance-summary', 'compliance_summary', []],
            [CatalogController::class, 'catalog_api', 'GET', 'service-reports', 'list_service_reports', []],
            [CatalogController::class, 'catalog_api', 'POST', 'service-reports', 'generate_service_report', []],
            [CatalogController::class, 'catalog_api', 'POST', "service-reports/$id/publish", 'publish_service_report', ['id' => $id]],
            [CatalogController::class, 'catalog_api', 'GET', $id, 'get', ['id' => $id]],
            [CatalogController::class, 'catalog_api', 'POST', "$id/submit", 'submit', ['id' => $id]],
            [CatalogController::class, 'catalog_api', 'POST', "$id/next_version", 'next_version', ['id' => $id]],
            [CatalogController::class, 'catalog_api', 'GET', "$id/documents/$id2", 'document_get', ['id' => $id, 'document_id' => $id2]],

            [CommercialController::class, 'commercial_api', 'GET', '', 'list', []],
            [CommercialController::class, 'commercial_api', 'POST', '', 'create', []],
            [CommercialController::class, 'commercial_api', 'GET', 'settings', 'settings_read', []],
            [CommercialController::class, 'commercial_api', 'POST', 'settings', 'settings', []],
            [CommercialController::class, 'commercial_api', 'GET', 'options', 'options', []],
            [CommercialController::class, 'commercial_api', 'GET', $id, 'get', ['id' => $id]],
            [CommercialController::class, 'commercial_api', 'POST', $id, 'update', ['id' => $id]],
            [CommercialController::class, 'commercial_api', 'POST', "$id/archive", 'archive', ['id' => $id]],
            [CommercialController::class, 'commercial_api', 'GET', "$id/billing-statement", 'billing_statement', ['id' => $id]],
            [CommercialController::class, 'commercial_api', 'GET', "$id/sites/$id2", 'site_get', ['id' => $id, 'site_id' => $id2]],
            [CommercialController::class, 'commercial_api', 'POST', "$id/sites/$id2", 'update_site', ['id' => $id, 'site_id' => $id2]],
            [CommercialController::class, 'commercial_api', 'POST', "$id/sites/$id2/transfer", 'transfer_site', ['id' => $id, 'site_id' => $id2]],
            [CommercialController::class, 'commercial_api', 'POST', "$id/contacts/$id2", 'save_contact', ['id' => $id, 'contact_id' => $id2]],
            [CommercialController::class, 'commercial_api', 'POST', "$id/contacts/$id2/archive", 'archive_contact', ['id' => $id, 'contact_id' => $id2]],

            [ProfitabilityController::class, 'profitability_api', 'GET', '', 'list', []],
            [ProfitabilityController::class, 'profitability_api', 'GET', 'settings', 'settings_read', []],
            [ProfitabilityController::class, 'profitability_api', 'POST', 'settings', 'settings', []],
            [ProfitabilityController::class, 'profitability_api', 'POST', 'policies', 'policy', []],
            [ProfitabilityController::class, 'profitability_api', 'GET', 'rollup', 'rollup', []],
            [ProfitabilityController::class, 'profitability_api', 'GET', 'pnl', 'contract_pnl', []],
            [ProfitabilityController::class, 'profitability_api', 'GET', "contracts/$id/pnl", 'contract_pnl', ['id' => $id]],
            [ProfitabilityController::class, 'profitability_api', 'GET', $id, 'get', ['id' => $id]],
            [ProfitabilityController::class, 'profitability_api', 'POST', "$id/costs", 'record', ['id' => $id]],

            [DeviceController::class, 'device_api', 'GET', '', 'list', []],
            [DeviceController::class, 'device_api', 'POST', '', 'create', []],
            [DeviceController::class, 'device_api', 'GET', 'settings', 'settings', []],
            [DeviceController::class, 'device_api', 'POST', 'settings', 'settings', []],
            [DeviceController::class, 'device_api', 'GET', 'options', 'options', []],
            [DeviceController::class, 'device_api', 'GET', 'lookup', 'lookup', []],
            [DeviceController::class, 'device_api', 'GET', 'scan', 'scan_qr', []],
            [DeviceController::class, 'device_api', 'GET', $id, 'get', ['id' => $id]],
            [DeviceController::class, 'device_api', 'GET', "$id/readings", 'list_readings', ['id' => $id]],
            [DeviceController::class, 'device_api', 'POST', "$id/install", 'install', ['id' => $id]],
            [DeviceController::class, 'device_api', 'POST', "$id/assign_qr", 'assign_qr', ['id' => $id]],

            [InspectionController::class, 'inspection_api', 'GET', '', 'list', []],
            [InspectionController::class, 'inspection_api', 'POST', '', 'create', []],
            [InspectionController::class, 'inspection_api', 'GET', 'settings', 'settings', []],
            [InspectionController::class, 'inspection_api', 'POST', 'settings', 'settings', []],
            [InspectionController::class, 'inspection_api', 'GET', 'options', 'options', []],
            [InspectionController::class, 'inspection_api', 'GET', $id, 'get', ['id' => $id]],
            [InspectionController::class, 'inspection_api', 'GET', "$id/proposals", 'list_proposals', ['id' => $id]],
            [InspectionController::class, 'inspection_api', 'POST', "$id/start", 'start', ['id' => $id]],
            [InspectionController::class, 'inspection_api', 'POST', "$id/decline_proposal", 'decline_proposal', ['id' => $id]],
            [InspectionController::class, 'inspection_api', 'GET', "$id/attachments/$id2", 'attachment_get', ['id' => $id, 'attachment_id' => $id2]],

            [PlaybookController::class, 'playbook_api', 'GET', '', 'list', []],
            [PlaybookController::class, 'playbook_api', 'POST', '', 'start_run', []],
            [PlaybookController::class, 'playbook_api', 'GET', 'settings', 'settings', []],
            [PlaybookController::class, 'playbook_api', 'POST', 'settings', 'settings', []],
            [PlaybookController::class, 'playbook_api', 'GET', 'options', 'options', []],
            [PlaybookController::class, 'playbook_api', 'GET', 'completion-check', 'completion_check', []],
            [PlaybookController::class, 'playbook_api', 'POST', 'briefs', 'save_brief', []],
            [PlaybookController::class, 'playbook_api', 'POST', 'templates', 'publish_template', []],
            [PlaybookController::class, 'playbook_api', 'POST', 'templates/retire', 'retire_template', []],
            [PlaybookController::class, 'playbook_api', 'POST', 'assignments', 'assign_template', []],
            [PlaybookController::class, 'playbook_api', 'GET', $id, 'get', ['id' => $id]],
            [PlaybookController::class, 'playbook_api', 'POST', "$id/acknowledge", 'acknowledge', ['id' => $id]],

            [CallbackController::class, 'callback_api', 'GET', '', 'list', []],
            [CallbackController::class, 'callback_api', 'POST', '', 'create', []],
            [CallbackController::class, 'callback_api', 'GET', 'settings', 'settings', []],
            [CallbackController::class, 'callback_api', 'POST', 'settings', 'settings', []],
            [CallbackController::class, 'callback_api', 'GET', 'options', 'options', []],
            [CallbackController::class, 'callback_api', 'GET', 'report', 'report', []],
            [CallbackController::class, 'callback_api', 'GET', 'policies', 'policies', []],
            [CallbackController::class, 'callback_api', 'POST', 'policies', 'create_policy', []],
            [CallbackController::class, 'callback_api', 'POST', 'policies/assign', 'assign_policy', []],
            [CallbackController::class, 'callback_api', 'GET', $id, 'get', ['id' => $id]],
            [CallbackController::class, 'callback_api', 'GET', "$id/attachments/$id2", 'attachment_get', ['id' => $id, 'attachment_id' => $id2]],
            [CallbackController::class, 'callback_api', 'POST', "$id/assess-coverage", 'assess', ['id' => $id]],
            [CallbackController::class, 'callback_api', 'POST', "$id/visit-cost", 'visit_cost', ['id' => $id]],
            [CallbackController::class, 'callback_api', 'POST', "$id/accept-quote", 'accept_quote', ['id' => $id]],

            [PricingController::class, 'pricing_api', 'GET', 'rules', 'list_rules', []],
            [PricingController::class, 'pricing_api', 'POST', 'rules', 'upsert_rule', []],
            [PricingController::class, 'pricing_api', 'POST', 'recommend', 'recommend', []],
            [PricingController::class, 'pricing_api', 'GET', 'margin-analytics', 'margin_analytics', []],

            [InventoryScanController::class, 'inventory_scan_api', 'GET', 'lookup', 'lookup_barcode', []],
            [InventoryScanController::class, 'inventory_scan_api', 'POST', 'consume', 'scan_consume', []],
            [InventoryScanController::class, 'inventory_scan_api', 'GET', 'history', 'list_scans', []],
            [InventoryScanController::class, 'inventory_scan_api', 'POST', "items/$id/barcode", 'assign_barcode', ['id' => $id]],

            [Phase9Controller::class.'@handleFleet', 'fleet_api', 'GET', 'vehicles', 'list_vehicles', []],
            [Phase9Controller::class.'@handleFleet', 'fleet_api', 'POST', 'vehicles', 'create_vehicle', []],
            [Phase9Controller::class.'@handleFleet', 'fleet_api', 'GET', 'maintenance', 'list_maintenance', []],
            [Phase9Controller::class.'@handleFleet', 'fleet_api', 'GET', 'dashboard', 'dashboard', []],
            [Phase9Controller::class.'@handleFleet', 'fleet_api', 'POST', "vehicles/$id/maintenance", 'log_maintenance', ['id' => $id]],
            [Phase9Controller::class.'@handleFleet', 'fleet_api', 'POST', "vehicles/$id/telematics", 'ingest_telematics', ['id' => $id]],
            [Phase9Controller::class.'@handleTriage', 'triage_api', 'GET', 'articles', 'list_articles', []],
            [Phase9Controller::class.'@handleTriage', 'triage_api', 'POST', 'articles', 'upsert_article', []],
            [Phase9Controller::class.'@handleTriage', 'triage_api', 'POST', 'message', 'triage', []],
            [Phase9Controller::class.'@handleTriage', 'triage_api', 'GET', 'sessions', 'list_sessions', []],
            [Phase9Controller::class.'@handleTriage', 'triage_api', 'POST', "sessions/$id/handoff", 'handoff_to_csr', ['id' => $id]],
            [Phase9Controller::class.'@handleVoip', 'voip_api', 'GET', 'config', 'dialer_config', []],
            [Phase9Controller::class.'@handleVoip', 'voip_api', 'POST', 'calls', 'initiate_call', []],
            [Phase9Controller::class.'@handleVoip', 'voip_api', 'GET', 'calls', 'list_calls', []],
            [Phase9Controller::class.'@handleVoip', 'voip_api', 'POST', "calls/$id/complete", 'complete_call', ['id' => $id]],
            [Phase9Controller::class.'@handleOfflineSync', 'offline_sync_api', 'GET', 'map-packs', 'list_map_packs', []],
            [Phase9Controller::class.'@handleOfflineSync', 'offline_sync_api', 'POST', 'map-packs', 'upsert_map_pack', []],
            [Phase9Controller::class.'@handleOfflineSync', 'offline_sync_api', 'POST', 'route-bundle', 'prepare_route_bundle', []],
            [Phase9Controller::class.'@handleOfflineSync', 'offline_sync_api', 'GET', 'route-bundle', 'get_route_bundle', []],
            [Phase9Controller::class.'@handleOfflineSync', 'offline_sync_api', 'POST', 'events', 'sync_events', []],
        ];
    }

    #[DataProvider('routes')]
    public function test_routes_dispatch_one_sql_call_with_the_verified_identity(string $controller, string $function, string $method, string $path, string $action, array $ids): void
    {
        $this->fake(['answer' => $action]);
        $response = $this->invoke($controller, $this->request($method, ['note' => 'kept']), $path);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['answer' => $action], $response->getData(true));
        $this->assertCount(1, $this->queries);
        [$sql, $bindings] = $this->queries[0];
        $this->assertStringContainsString("SELECT $function(", $sql);
        $this->assertSame([$action, self::TENANT, self::ACTOR], array_slice($bindings, 0, 3));
        $this->assertSame(['note' => 'kept'] + $ids, json_decode($bindings[3], true));
    }

    public static function controllers(): array
    {
        return [
            'recurring' => [RecurringController::class, 100000],
            'catalog' => [CatalogController::class, 3000000],
            'commercial' => [CommercialController::class, 100000],
            'profitability' => [ProfitabilityController::class, 100000],
            'device' => [DeviceController::class, 100000],
            'inspection' => [InspectionController::class, 1500000],
            'playbook' => [PlaybookController::class, 200000],
            'callback' => [CallbackController::class, 1500000],
            'pricing' => [PricingController::class, 200000, 'rules'],
            'inventory scan' => [InventoryScanController::class, 200000, 'history'],
            'fleet' => [Phase9Controller::class.'@handleFleet', 200000, 'vehicles'],
            'triage' => [Phase9Controller::class.'@handleTriage', 200000, 'articles'],
            'voip' => [Phase9Controller::class.'@handleVoip', 200000, 'calls'],
            'offline sync' => [Phase9Controller::class.'@handleOfflineSync', 200000, 'map-packs'],
        ];
    }

    #[DataProvider('controllers')]
    public function test_unknown_paths_are_404_without_touching_sql(string $controller, int $limit, string $readPath = ''): void
    {
        $this->fake();
        $id = self::ID;
        foreach ([['DELETE', ''], ['GET', 'nope'], ['POST', "$id/not-an-action"], ['GET', "$id/not-an-action"], ['PATCH', $id]] as [$method, $path]) {
            $this->assertSame(404, $this->httpStatus(fn () => $this->invoke($controller, $this->request($method), $path)), "$method /$path");
        }
        $this->assertSame([], $this->queries);
    }

    #[DataProvider('controllers')]
    public function test_oversized_bodies_are_rejected_before_sql(string $controller, int $limit, string $readPath = ''): void
    {
        $this->fake();
        $raw = json_encode(['blob' => str_repeat('x', $limit)]);
        $this->assertSame(413, $this->httpStatus(fn () => $this->invoke($controller, $this->request('POST', [], null, $raw), '')));
        $this->assertSame([], $this->queries);
    }

    #[DataProvider('controllers')]
    public function test_sql_errors_map_to_statuses_without_leaking_detail(string $controller, int $limit, string $readPath = ''): void
    {
        foreach (['P0404' => 404, 'P0409' => 409, '22P02' => 400, '23505' => 409, 'XX000' => 500] as $code => $status) {
            $this->fake($this->queryError($code));
            $response = $this->invoke($controller, $this->request('GET'), $readPath);
            $this->assertSame($status, $response->getStatusCode(), "$controller $code");
            if ($controller !== CallbackController::class || !str_starts_with($code, 'P0')) {
                // Callbacks deliberately pass RAISE messages through; see the test below.
                $this->assertStringNotContainsString('sensitive', $response->getContent());
            }
        }
    }

    public function test_callback_errors_surface_the_sql_raise_message_only(): void
    {
        $this->fake($this->queryError('P0409', "ERROR:  Callback already resolved\nCONTEXT:  PL/pgSQL function callback_api line 9"));
        $response = (new CallbackController())->handle($this->request('GET'), '');
        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame(['error' => 'Callback already resolved'], $response->getData(true));

        $this->answer = $this->queryError('23514');
        $this->assertSame(['error' => 'Invalid callback fields'], (new CallbackController())->handle($this->request('GET'), '')->getData(true));

        $this->answer = $this->queryError('XX000');
        $this->assertSame(['error' => 'Callback operation failed'], (new CallbackController())->handle($this->request('GET'), '')->getData(true));
    }

    public function test_callback_events_open_a_server_sent_event_stream_after_one_read(): void
    {
        $this->fake(['callbacks' => []]);
        $response = (new CallbackController())->handle($this->request('GET'), 'events');
        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame('text/event-stream', $response->headers->get('Content-Type'));
        $this->assertSame('no', $response->headers->get('X-Accel-Buffering'));
        $this->assertSame('list', $this->queries[0][1][0]);
    }

    public static function badTokens(): array
    {
        $valid = self::token();
        [$h, $p] = explode('.', $valid);
        return [
            'two parts' => ["$h.$p", 401],
            'bad characters' => ["$h.$p.not+base64url", 401],
            'wrong algorithm' => [self::token([], ['alg' => 'none']), 401],
            'wrong secret' => [self::token([], ['alg' => 'HS256'], 'other-secret'), 401],
            'expired' => [self::token(['exp' => time() - 1]), 401],
            'exp not numeric' => [self::token(['exp' => 'tomorrow']), 401],
            'not yet valid' => [self::token(['nbf' => time() + 600]), 401],
            'nbf not numeric' => [self::token(['nbf' => 'now']), 401],
            'tenant not a uuid' => [self::token(['tenantId' => 'acme']), 401],
            'actor missing' => [self::token(['id' => null]), 401],
        ];
    }

    #[DataProvider('badTokens')]
    public function test_identity_is_rejected_unless_the_jwt_is_valid(string $token, int $status): void
    {
        $this->fake();
        $this->assertSame($status, $this->httpStatus(fn () => (new RecurringController())->handle($this->request('GET', [], $token), '')));
        $this->assertSame([], $this->queries);
    }

    public function test_a_valid_nbf_is_accepted(): void
    {
        $this->assertSame([self::TENANT, self::ACTOR], (new CallbackController())->actor($this->request('GET', [], self::token(['nbf' => time() - 5]))));
    }

    public function test_missing_secret_or_token_is_refused(): void
    {
        $request = Request::create('/api/v1/x', 'GET');
        $this->assertSame(401, $this->httpStatus(fn () => (new CallbackController())->actor($request)));
        putenv('JWT_SECRET');
        $this->assertSame(503, $this->httpStatus(fn () => (new CallbackController())->actor($this->request('GET'))));
    }
}
