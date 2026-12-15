<?php

namespace Tests\Feature;

use App\Domains\CRM\Controllers\VisitCalendarController;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Feature #24: projected visits and reminder settings. Policy lives in PostgreSQL visit_calendar_api; this covers the Laravel transport. */
class VisitCalendarTest extends TestCase
{
    private const SECRET = 'visit-calendar-test-secret';
    private const TENANT = '10000000-0000-0000-0000-000000000001';
    private const ACTOR = '20000000-0000-0000-0000-000000000002';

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
            ? Request::create('/api/v1/visit-calendar', 'GET', $body)
            : Request::create('/api/v1/visit-calendar', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode((object) $body));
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
        $e = new QueryException('pgsql', 'SELECT visit_calendar_api(...)', [], new \PDOException($message));
        $e->errorInfo = [$code, 7, $message];
        return $e;
    }

    public static function routes(): array
    {
        return [
            ['GET', 'projected', 'projected', ['from' => '2026-12-01', 'through' => '2027-01-01']],
            ['GET', 'settings', 'settings', []],
            ['PUT', 'settings', 'save_settings', ['reminder_same_day' => true]],
            ['PUT', '/settings/', 'save_settings', ['completed_notice' => false]],
        ];
    }

    #[DataProvider('routes')]
    public function test_routes_dispatch_with_the_verified_identity(string $method, string $path, string $action, array $body): void
    {
        $this->fake();
        $response = (new VisitCalendarController())->handle($this->request($method, $body), $path);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        [$sql, $bindings] = $this->queries[0];
        $this->assertStringContainsString('visit_calendar_api(', $sql);
        $this->assertSame([$action, self::TENANT, self::ACTOR], array_slice($bindings, 0, 3));
        $this->assertEquals((object) $body, json_decode($bindings[3]));
    }

    public function test_projected_visits_are_returned_as_an_array(): void
    {
        $this->fake([['id' => 'projected-x-1', 'status' => 'projected']]);
        $response = (new VisitCalendarController())->handle($this->request('GET'), 'projected');
        $this->assertSame([['id' => 'projected-x-1', 'status' => 'projected']], $response->getData(true));
    }

    public function test_unknown_paths_are_404_and_never_query(): void
    {
        $this->fake();
        foreach ([['PUT', 'projected'], ['POST', 'settings'], ['GET', 'reminders'], ['DELETE', 'settings'], ['GET', '']] as [$method, $path]) {
            try {
                (new VisitCalendarController())->handle($this->request($method), $path);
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
            (new VisitCalendarController())->handle($this->request('GET', [], false), 'settings');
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
            (new VisitCalendarController())->handle($this->request('PUT', ['x' => str_repeat('A', VisitCalendarController::MAX_BODY)]), 'settings');
            $this->fail('should be 413');
        } catch (HttpException $e) {
            $this->assertSame(413, $e->getStatusCode());
        }
    }

    public function test_policy_messages_pass_through(): void
    {
        $this->fake($this->queryError('P0403', "ERROR:  Only managers can change visit reminders\nCONTEXT:  PL/pgSQL function"));
        $response = (new VisitCalendarController())->handle($this->request('PUT'), 'settings');
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(['error' => 'Only managers can change visit reminders'], $response->getData(true));
    }

    public static function errors(): array
    {
        return [['P0400', 400], ['P0401', 401], ['P0404', 404], ['P0409', 409], ['22P02', 400], ['22008', 400], ['XX000', 500]];
    }

    #[DataProvider('errors')]
    public function test_errors_map_to_http_and_hide_internals(string $code, int $status): void
    {
        $this->fake($this->queryError($code));
        $response = (new VisitCalendarController())->handle($this->request('GET'), 'projected');
        $this->assertSame($status, $response->getStatusCode());
        if (!str_starts_with($code, 'P04')) {
            $this->assertStringNotContainsString('sensitive', $response->getData(true)['error']);
        }
    }

    public function test_policy_message_parsing(): void
    {
        $this->assertNull(VisitCalendarController::policyMessage('22P02', 'ERROR: x'));
        $this->assertNull(VisitCalendarController::policyMessage('P0400', null));
        $this->assertNull(VisitCalendarController::policyMessage('P0400', 'ERROR:   '));
        $this->assertSame('Choose a valid date range of at most 62 days', VisitCalendarController::policyMessage('P0400', "ERROR:  Choose a valid date range of at most 62 days\nCONTEXT: x"));
    }
}
