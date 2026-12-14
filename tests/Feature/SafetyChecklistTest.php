<?php

namespace Tests\Feature;

use App\Domains\CRM\Controllers\SafetyController;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Feature #27: OSHA/EPA safety checklists. Policy lives in PostgreSQL safety_api; this covers the Laravel transport. */
class SafetyChecklistTest extends TestCase
{
    private const SECRET = 'safety-test-secret';
    private const TENANT = '10000000-0000-0000-0000-000000000001';
    private const ACTOR = '20000000-0000-0000-0000-000000000002';
    private const JOB = '30000000-0000-0000-0000-000000000003';
    private const ITEM = '40000000-0000-0000-0000-000000000004';

    /** @var array<int, array{0: string, 1: array}> */
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        putenv('JWT_SECRET='.self::SECRET);
        $_ENV['JWT_SECRET'] = self::SECRET;
    }

    protected function tearDown(): void
    {
        putenv('JWT_SECRET');
        unset($_ENV['JWT_SECRET']);
        parent::tearDown();
    }

    private function fake(mixed $answer = null): void
    {
        DB::shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());
        DB::shouldReceive('selectOne')->andReturnUsing(function ($sql, $bindings) use ($answer) {
            $this->queries[] = [$sql, $bindings];
            if ($answer instanceof \Throwable) throw $answer;
            return (object) ['result' => json_encode($answer ?? ['ok' => true])];
        });
    }

    private function request(string $method, array $body = [], bool $auth = true): Request
    {
        $request = $method === 'GET'
            ? Request::create('/api/v1/safety', 'GET', $body)
            : Request::create('/api/v1/safety', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode((object) $body));
        if ($auth) {
            $encode = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $claims = ['id' => self::ACTOR, 'tenantId' => self::TENANT, 'exp' => time() + 60];
            $value = $encode(json_encode(['alg' => 'HS256'])).'.'.$encode(json_encode($claims));
            $request->headers->set('Authorization', 'Bearer '.$value.'.'.$encode(hash_hmac('sha256', $value, self::SECRET, true)));
        }
        return $request;
    }

    private function queryError(string $code, string $message = 'ERROR:  sensitive internal detail'): QueryException
    {
        $e = new QueryException('pgsql', 'SELECT safety_api(...)', [], new \PDOException($message));
        $e->errorInfo = [$code, 7, $message];
        return $e;
    }

    public static function routes(): array
    {
        return [
            ['GET', 'checklists', 'checklists', []],
            ['POST', 'checklists', 'save_checklist', []],
            ['POST', 'checklists/'.self::ITEM, 'save_checklist', ['id' => self::ITEM]],
            ['GET', 'jobs/'.self::JOB.'/requirements', 'requirements', ['job_id' => self::JOB]],
            ['POST', 'jobs/'.self::JOB.'/logs', 'submit', ['job_id' => self::JOB]],
            ['GET', 'logs', 'logs', []],
            ['GET', 'logs/'.self::ITEM, 'log', ['id' => self::ITEM]],
            ['GET', 'summary', 'summary', []],
        ];
    }

    #[DataProvider('routes')]
    public function test_routes_dispatch_with_the_verified_identity(string $method, string $path, string $action, array $expected): void
    {
        $this->fake();
        $response = (new SafetyController())->handle($this->request($method, ['tenant_id' => 'forged', 'id' => 'forged', 'job_id' => 'forged']), $path);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        [$sql, $bindings] = $this->queries[0];
        $this->assertStringContainsString('safety_api(', $sql);
        $this->assertSame([$action, self::TENANT, self::ACTOR], array_slice($bindings, 0, 3));
        $body = json_decode($bindings[3], true);
        foreach ($expected as $key => $value) {
            $this->assertSame($value, $body[$key]);
        }
    }

    public function test_unknown_paths_are_404_and_never_query(): void
    {
        $this->fake();
        foreach ([['GET', 'jobs/'.self::JOB.'/logs'], ['POST', 'logs/'.self::ITEM], ['GET', 'checklists/not-a-uuid'], ['DELETE', 'checklists']] as [$method, $path]) {
            try {
                (new SafetyController())->handle($this->request($method), $path);
                $this->fail("$method $path should be 404");
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
        $this->assertSame([], $this->queries);
    }

    public function test_unauthenticated_requests_are_rejected_before_querying(): void
    {
        $this->fake();
        try {
            (new SafetyController())->handle($this->request('GET', [], false), 'checklists');
            $this->fail('should be 401');
        } catch (HttpException $e) {
            $this->assertSame(401, $e->getStatusCode());
        }
        $this->assertSame([], $this->queries);
    }

    public function test_oversized_bodies_are_rejected(): void
    {
        $this->fake();
        try {
            (new SafetyController())->handle($this->request('POST', ['ppe_photo_data_url' => str_repeat('A', SafetyController::MAX_BODY)]), 'jobs/'.self::JOB.'/logs');
            $this->fail('should be 413');
        } catch (HttpException $e) {
            $this->assertSame(413, $e->getStatusCode());
        }
    }

    public function test_policy_messages_reach_the_technician(): void
    {
        $this->fake($this->queryError('P0409', "ERROR:  Complete the safety checklist before starting this job\nCONTEXT:  PL/pgSQL function"));
        $response = (new SafetyController())->handle($this->request('POST'), 'jobs/'.self::JOB.'/logs');
        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame(['error' => 'Complete the safety checklist before starting this job'], $response->getData(true));
    }

    public static function errors(): array
    {
        return [['P0403', 403], ['P0404', 404], ['P0503', 503], ['22P02', 400], ['23514', 400], ['23505', 409], ['XX000', 500]];
    }

    #[DataProvider('errors')]
    public function test_errors_map_to_http_and_hide_internals(string $code, int $status): void
    {
        $this->fake($this->queryError($code));
        $response = (new SafetyController())->handle($this->request('GET'), 'summary');
        $this->assertSame($status, $response->getStatusCode());
        if (!str_starts_with($code, 'P04')) {
            $this->assertStringNotContainsString('sensitive', $response->getData(true)['error']);
        }
    }

    public function test_policy_message_parsing(): void
    {
        $this->assertNull(SafetyController::policyMessage('22P02', 'ERROR: x'));
        $this->assertNull(SafetyController::policyMessage('P0400', null));
        $this->assertNull(SafetyController::policyMessage('P0400', 'ERROR:   '));
        $this->assertSame('A PPE photo is required for this job', SafetyController::policyMessage('P0400', "ERROR:  A PPE photo is required for this job\nCONTEXT: x"));
    }
}
