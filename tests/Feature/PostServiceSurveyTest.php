<?php

namespace Tests\Feature;

use App\Domains\CRM\Services\HealthScoreService;
use App\Domains\CRM\Services\PostServiceSurvey;
use App\Domains\Dispatch\Controllers\JobController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Feature #20: post-service survey trigger and the NPS factor in the health score. */
class PostServiceSurveyTest extends TestCase
{
    private const JOB = '00000000-0000-0000-0000-000000000010';
    private const DETRACTOR = ['score' => 3, 'category' => 'detractor', 'adjustment' => -20, 'respondedAt' => '2026-12-01T00:00:00', 'surveyId' => 's-1'];

    /** @var array<int, array{0: string, 1: array}> */
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setEnv('CUSTOMER_PORTAL_URL', 'https://portal.example.test');
        $this->setEnv('JWT_SECRET', 'nps-test-secret');
    }

    protected function tearDown(): void
    {
        $this->setEnv('CUSTOMER_PORTAL_URL', null);
        $this->setEnv('JWT_SECRET', null);
        parent::tearDown();
    }

    private function setEnv(string $name, ?string $value): void
    {
        if ($value === null) { putenv($name); unset($_ENV[$name]); return; }
        putenv("{$name}={$value}");
        $_ENV[$name] = $value;
    }

    /** Fakes DB::selectOne with a queue of answers (an exception is thrown instead of returned). */
    private function fakeSelects(array $answers): void
    {
        DB::shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());
        DB::shouldReceive('selectOne')->andReturnUsing(function ($sql, $bindings) use (&$answers) {
            $this->queries[] = [$sql, $bindings];
            $answer = array_shift($answers);
            if ($answer instanceof \Throwable) throw $answer;
            return $answer;
        });
    }

    private function request(): Request
    {
        $encode = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $claims = ['id' => '20000000-0000-0000-0000-000000000002', 'tenantId' => '10000000-0000-0000-0000-000000000001', 'exp' => time() + 60, 'role' => 'SUPER_ADMIN'];
        $value = $encode(json_encode(['alg' => 'HS256'])).'.'.$encode(json_encode($claims));
        $token = $value.'.'.$encode(hash_hmac('sha256', $value, 'nps-test-secret', true));
        $request = Request::create('/api/v1/jobs/'.self::JOB, 'PATCH');
        $request->headers->set('Authorization', 'Bearer '.$token);
        return $request;
    }

    private function run_(string $action): mixed
    {
        $controller = new JobController();
        $run = new \ReflectionMethod($controller, 'run');
        return $run->invoke($controller, $this->request(), $action, ['id' => self::JOB]);
    }

    public function test_queue_calls_shared_sql_with_job_and_portal(): void
    {
        $this->fakeSelects([(object) ['id' => 'survey-1']]);
        $this->assertSame('survey-1', PostServiceSurvey::queueForJob(self::JOB));
        $this->assertStringContainsString('queue_post_service_survey(', $this->queries[0][0]);
        $this->assertSame([self::JOB, 'https://portal.example.test'], $this->queries[0][1]);
    }

    public function test_queue_returns_null_when_nothing_was_queued_or_portal_unset(): void
    {
        $this->fakeSelects([(object) ['id' => null]]);
        $this->assertNull(PostServiceSurvey::queueForJob(self::JOB));
        $this->setEnv('CUSTOMER_PORTAL_URL', null);
        $this->assertNull(PostServiceSurvey::queueForJob(self::JOB));
        $this->assertCount(1, $this->queries);
    }

    public function test_queue_never_throws(): void
    {
        $this->fakeSelects([new \RuntimeException('function does not exist')]);
        $this->assertNull(PostServiceSurvey::queueForJob(self::JOB));
    }

    public static function completingActions(): array
    {
        return [['update'], ['clock_out']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('completingActions')]
    public function test_completing_a_job_queues_its_survey(string $action): void
    {
        $this->fakeSelects([(object) ['result' => json_encode(['id' => self::JOB, 'status' => 'completed'])], (object) ['id' => 'survey-1']]);
        $this->assertSame(['id' => self::JOB, 'status' => 'completed'], $this->run_($action));
        $this->assertCount(2, $this->queries);
        $this->assertStringContainsString('queue_post_service_survey(', $this->queries[1][0]);
        $this->assertSame(self::JOB, $this->queries[1][1][0]);
    }

    public function test_other_statuses_and_actions_queue_nothing(): void
    {
        $this->fakeSelects([
            (object) ['result' => json_encode(['id' => self::JOB, 'status' => 'in_progress'])],
            (object) ['result' => json_encode(['id' => self::JOB, 'status' => 'completed'])],
        ]);
        $this->run_('clock_in');
        $this->run_('record_signature');
        $this->assertCount(2, $this->queries);
    }

    public function test_job_update_still_succeeds_when_survey_fails(): void
    {
        $this->fakeSelects([(object) ['result' => json_encode(['id' => self::JOB, 'status' => 'completed'])], new \RuntimeException('boom')]);
        $this->assertSame(['id' => self::JOB, 'status' => 'completed'], $this->run_('clock_out'));
    }

    public function test_nps_signal_reads_shared_sql(): void
    {
        $this->fakeSelects([(object) ['signal' => json_encode(self::DETRACTOR)], (object) ['signal' => null], new \RuntimeException('missing')]);
        $this->assertSame(self::DETRACTOR, PostServiceSurvey::npsSignal('c-1'));
        $this->assertStringContainsString('customer_nps_signal(', $this->queries[0][0]);
        $this->assertNull(PostServiceSurvey::npsSignal('c-1'));
        $this->assertNull(PostServiceSurvey::npsSignal('c-1'));
    }

    public function test_nps_adjusts_the_health_score(): void
    {
        Schema::create('customers', function (Blueprint $t) { $t->string('id')->primary(); $t->string('name')->nullable(); });
        Schema::create('service_contracts', function (Blueprint $t) { $t->string('id')->primary(); $t->string('customer_id'); $t->string('status'); });
        Schema::create('contact_logs', function (Blueprint $t) { $t->string('id')->primary(); $t->string('customer_id'); $t->timestamp('chronological_timestamp')->nullable(); });
        Schema::create('customer_health_scores', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('customer_id'); $t->decimal('score'); $t->string('risk_level'); $t->text('factors')->nullable(); $t->timestamp('calculated_at')->nullable();
        });
        DB::table('customers')->insert([['id' => 'loyal'], ['id' => 'average'], ['id' => 'silent']]);
        DB::table('service_contracts')->insert([['id' => 'sc1', 'customer_id' => 'loyal', 'status' => 'active']]);
        DB::table('contact_logs')->insert([['id' => 'l1', 'customer_id' => 'loyal', 'chronological_timestamp' => now()]]);

        $service = new class extends HealthScoreService {
            public array $signals = [];
            protected function npsSignal(string $customerId): ?array { return $this->signals[$customerId] ?? null; }
        };
        $service->signals = [
            'loyal' => ['score' => 10, 'category' => 'promoter', 'adjustment' => 10],
            'average' => self::DETRACTOR,
        ];
        $service->calculateForAllCustomers();

        $scores = DB::table('customer_health_scores')->get()->keyBy('customer_id');
        $this->assertEquals(100, $scores['loyal']->score, 'promoter bonus is capped at 100');
        $this->assertEquals(30, $scores['average']->score);
        $this->assertSame('High', $scores['average']->risk_level, 'a detractor moves an average customer to high risk');
        $this->assertSame(self::DETRACTOR, json_decode($scores['average']->factors, true)['nps']);
        $this->assertEquals(50, $scores['silent']->score);
        $this->assertArrayNotHasKey('nps', json_decode($scores['silent']->factors, true));
    }
}
