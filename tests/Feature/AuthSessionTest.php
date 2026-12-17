<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AuthController;
use App\Http\Middleware\AuditMiddleware;
use App\Http\Middleware\UsageMetering;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Staff sign-in, the AuthenticateSession middleware, and the audit / usage middleware. */
class AuthSessionTest extends TestCase
{
    private const SECRET = 'auth-session-test-secret';
    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const MANAGER = '20000000-0000-4000-8000-000000000001';
    private const TECH = '20000000-0000-4000-8000-000000000002';
    private const PASSWORD = 'correct horse battery staple';

    private static ?string $hash = null;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('JWT_SECRET='.self::SECRET);
        config(['database.connections.authentication' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('authentication');
        $auth = DB::connection('authentication');
        $auth->statement('CREATE TABLE users (id TEXT PRIMARY KEY, tenant_id TEXT, email TEXT, role TEXT, password_hash TEXT)');
        // 600k PBKDF2 rounds is deliberately slow; derive the stored hash once per run.
        self::$hash ??= 'pbkdf2_sha256:600000:'.str_repeat('ab', 16).':'.hash_pbkdf2('sha256', self::PASSWORD, str_repeat('ab', 16), 600000, 64);
        $auth->table('users')->insert([
            ['id' => self::MANAGER, 'tenant_id' => self::TENANT, 'email' => 'manager@example.com', 'role' => 'MANAGER', 'password_hash' => self::$hash],
            ['id' => self::TECH, 'tenant_id' => self::TENANT, 'email' => 'tech@example.com', 'role' => 'TECHNICIAN', 'password_hash' => self::$hash],
        ]);
    }

    protected function tearDown(): void
    {
        putenv('JWT_SECRET');
        parent::tearDown();
    }

    private static function token(array $claims): string
    {
        $encode = fn ($v) => rtrim(strtr(base64_encode(json_encode($v)), '+/', '-_'), '=');
        $data = $encode(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$encode($claims + ['exp' => time() + 60]);
        return $data.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256', $data, self::SECRET, true)), '+/', '-_'), '=');
    }

    private function login(array $body): int|array
    {
        try {
            return (new AuthController())->login(Request::create('/api/v1/auth/login', 'POST', $body))->getData(true);
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
    }

    public function test_login_issues_a_one_hour_token_the_session_middleware_accepts(): void
    {
        $session = $this->login(['email' => '  Manager@Example.com ', 'password' => self::PASSWORD]);
        $this->assertSame(['id' => self::MANAGER, 'tenantId' => self::TENANT, 'role' => 'MANAGER', 'email' => 'manager@example.com'], $session['user']);

        $claims = json_decode(base64_decode(strtr(explode('.', $session['token'])[1], '-_', '+/')), true);
        $this->assertSame(3600, $claims['exp'] - $claims['iat']);

        $me = $this->withToken($session['token'])->getJson('/api/v1/auth/me');
        $me->assertOk()->assertExactJson(['user' => $session['user']]);
        $this->assertStringContainsString('no-store', $me->headers->get('Cache-Control'));
    }

    public function test_login_refusals(): void
    {
        $this->assertSame(401, $this->login(['email' => 'manager@example.com', 'password' => 'wrong']));
        $this->assertSame(401, $this->login(['email' => 'nobody@example.com', 'password' => self::PASSWORD]));
        $this->assertSame(401, $this->login(['email' => 'tech@example.com', 'password' => self::PASSWORD]), 'Technicians use the tech portal, not staff sign-in');
        $this->assertSame(400, $this->login(['email' => ['x'], 'password' => 'p']));
        $this->assertSame(400, $this->login(['email' => 'manager@example.com', 'password' => str_repeat('p', 1025)]));

        DB::connection('authentication')->table('users')->where('id', self::MANAGER)->update(['password_hash' => '$2y$10$legacy-bcrypt']);
        $this->assertSame(401, $this->login(['email' => 'manager@example.com', 'password' => self::PASSWORD]), 'Only the PBKDF2 format is accepted');

        putenv('JWT_SECRET');
        $this->assertSame(503, $this->login(['email' => 'manager@example.com', 'password' => self::PASSWORD]));
    }

    public function test_session_middleware_checks_the_user_still_matches_the_token(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withToken(self::token(['id' => self::MANAGER, 'tenantId' => self::TENANT, 'role' => 'SUPER_ADMIN']))
            ->getJson('/api/v1/auth/me')->assertStatus(401)->assertExactJson(['error' => 'Session is no longer valid']);
        $this->withToken(self::token(['id' => self::MANAGER, 'tenantId' => '10000000-0000-4000-8000-000000000002', 'role' => 'MANAGER']))
            ->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withToken(self::token(['id' => self::TECH, 'tenantId' => self::TENANT, 'role' => 'TECHNICIAN']))
            ->getJson('/api/v1/auth/me')->assertStatus(403)->assertExactJson(['error' => 'Insufficient permissions']);

        DB::connection('authentication')->statement('DROP TABLE users');
        $this->withToken(self::token(['id' => self::MANAGER, 'tenantId' => self::TENANT, 'role' => 'MANAGER']))
            ->getJson('/api/v1/auth/me')->assertStatus(503)->assertExactJson(['error' => 'Authentication unavailable']);
    }

    public function test_finance_and_hr_paths_need_a_manager_but_canonical_modules_do_not(): void
    {
        DB::connection('authentication')->table('users')->insert(['id' => '20000000-0000-4000-8000-000000000003', 'tenant_id' => self::TENANT, 'email' => 'csr@example.com', 'role' => 'CUSTOMER_SERVICE_REP', 'password_hash' => 'x']);
        $csr = self::token(['id' => '20000000-0000-4000-8000-000000000003', 'tenantId' => self::TENANT, 'role' => 'CUSTOMER_SERVICE_REP']);
        $this->withToken($csr)->getJson('/api/v1/hr/courses')->assertStatus(403);
        $this->withToken($csr)->getJson('/api/v1/invoices')->assertStatus(403);

        $tech = self::token(['id' => self::TECH, 'tenantId' => self::TENANT, 'role' => 'TECHNICIAN']);
        $this->withToken($tech)->getJson('/api/v1/pricing/nope')->assertStatus(404);
    }

    public function test_public_paths_skip_authentication(): void
    {
        Route::get('/health', fn () => response()->json(['ok' => true]));
        $this->getJson('/health')->assertOk();
        $this->call('OPTIONS', '/api/v1/auth/me')->assertDontSee('Sign in to use callbacks');
    }

    private function captureStatements(): \ArrayObject
    {
        $captured = new \ArrayObject();
        DB::shouldReceive('statement')->andReturnUsing(function ($sql, $bindings) use ($captured) {
            $captured[] = [$sql, $bindings];
            return true;
        });
        return $captured;
    }

    private function signedIn(string $method, string $uri, array $body = []): Request
    {
        $request = Request::create($uri, $method, $body, [], [], ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'phpunit']);
        $request->setUserResolver(fn () => (object) ['id' => self::MANAGER, 'tenant_id' => self::TENANT, 'role' => 'MANAGER']);
        return $request;
    }

    public function test_audit_records_writes_with_the_entity_from_the_path(): void
    {
        $captured = $this->captureStatements();
        $next = fn () => response('ok');
        $audit = new AuditMiddleware();
        $id = '90000000-0000-4000-8000-000000000001';

        $this->assertSame('ok', $audit->handle($this->signedIn('PATCH', "/api/v1/jobs/$id/status", ['status' => 'completed']), $next)->getContent());
        $audit->handle($this->signedIn('GET', "/api/v1/jobs/$id"), $next);
        $audit->handle($this->signedIn('POST', '/api/v1/auth/login', ['password' => 'secret']), $next);
        $audit->handle(Request::create('/api/v1/quotes', 'POST'), $next);

        $this->assertCount(2, $captured, 'Reads and sign-in are not audited');
        [$sql, $bindings] = $captured[0];
        $this->assertStringContainsString('INSERT INTO audit_logs', $sql);
        $this->assertSame([self::TENANT, self::MANAGER, 'MANAGER', 'PATCH', 'jobs', $id, '{"status":"completed"}', '203.0.113.9', 'phpunit'], $bindings);
        $this->assertSame(['00000000-0000-0000-0000-000000000000', null, null, 'POST', 'quotes', '00000000-0000-0000-0000-000000000000'], array_slice($captured[1][1], 0, 6));

        DB::shouldReceive('statement')->andThrow(new \RuntimeException('audit table missing'));
        $this->assertSame('ok', $audit->handle($this->signedIn('DELETE', '/api/v1/jobs'), $next)->getContent(), 'Audit failures never fail the request');
    }

    public function test_usage_metering_counts_api_calls_per_tenant(): void
    {
        $captured = $this->captureStatements();
        $next = fn () => response('ok');
        $metering = new UsageMetering();

        $metering->handle($this->signedIn('GET', '/api/v1/jobs'), $next);
        $metering->handle($this->signedIn('GET', '/health'), $next);
        $this->assertCount(1, $captured);
        $this->assertSame([self::TENANT, 'api/v1/jobs', 'GET'], $captured[0][1]);

        DB::shouldReceive('statement')->andThrow(new \RuntimeException('metrics table missing'));
        $this->assertSame('ok', $metering->handle($this->signedIn('GET', '/api/v1/jobs'), $next)->getContent());
    }
}
