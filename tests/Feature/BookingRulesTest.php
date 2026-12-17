<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BookingController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Slot capacity and the reschedule/cancel rules (notice period, blackout dates, final statuses). */
class BookingRulesTest extends TestCase
{
    private const JOB = '90000000-0000-4000-8000-000000000001';

    /** @var list<array{0: string, 1: array}> */
    private array $statements = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        putenv('BOOKING_BLACKOUT_DATES');
        putenv('BOOKING_MIN_NOTICE_HOURS');
        parent::tearDown();
    }

    private function job(?object $row): void
    {
        DB::shouldReceive('selectOne')->with('SELECT id, status, scheduled_start FROM jobs WHERE id = ?', [self::JOB])->andReturn($row);
        DB::shouldReceive('statement')->andReturnUsing(function ($sql, $bindings) {
            $this->statements[] = [$sql, $bindings];
            return true;
        });
    }

    public function test_slots_fill_up_to_technician_capacity(): void
    {
        DB::shouldReceive('select')->once()->andReturn([
            (object) ['scheduled_start' => '2026-12-20 08:00:00', 'scheduled_end' => '2026-12-20 10:00:00'],
            (object) ['scheduled_start' => '2026-12-20 08:30:00', 'scheduled_end' => null],
            (object) ['scheduled_start' => '2026-12-20 12:00:00', 'scheduled_end' => '2026-12-20 13:00:00'],
        ]);
        DB::shouldReceive('selectOne')->once()->andReturn((object) ['cnt' => 2]);

        $slots = (new BookingController())->slots(Request::create('/', 'GET', ['date' => '2026-12-20']))->getData(true);
        $this->assertSame([
            ['time' => '08:00', 'available' => false],
            ['time' => '10:00', 'available' => true],
            ['time' => '12:00', 'available' => true],
            ['time' => '14:00', 'available' => true],
        ], $slots);
    }

    public function test_slots_fall_back_to_open_when_the_query_fails(): void
    {
        DB::shouldReceive('select')->andThrow(new \RuntimeException('db down'));
        $slots = (new BookingController())->slots(Request::create('/', 'GET', ['date' => '2026-12-20']))->getData(true);
        $this->assertSame([true, true, true, true], array_column($slots, 'available'));
    }

    public function test_store_treats_a_failed_repeat_check_as_a_new_customer(): void
    {
        DB::shouldReceive('selectOne')->andThrow(new \RuntimeException('db down'));
        DB::shouldReceive('statement')->once()->andReturn(true);
        $booked = (new BookingController())->store(Request::create('/', 'POST', ['date' => '2026-12-22', 'time' => '10:00']))->getData(true);
        $this->assertSame(['booked', 'draft', false], [$booked['status'], $booked['jobStatus'], $booked['autoApproved']]);
    }

    public function test_reschedule_moves_a_two_hour_window(): void
    {
        $this->job((object) ['id' => self::JOB, 'status' => 'scheduled', 'scheduled_start' => '2026-12-22 10:00:00']);
        $response = (new BookingController())->reschedule(Request::create('/', 'POST', ['date' => '2026-12-23', 'time' => '14:00']), self::JOB);

        $this->assertSame(['scheduled', true, '2026-12-23 14:00:00'], [$response->getData(true)['status'], $response->getData(true)['rescheduled'], $response->getData(true)['scheduledStart']]);
        [$sql, $bindings] = $this->statements[0];
        $this->assertStringContainsString('UPDATE jobs SET scheduled_start', $sql);
        $this->assertSame(['2026-12-23 14:00:00', '2026-12-23 16:00:00', self::JOB], [(string) $bindings[0], (string) $bindings[1], $bindings[2]]);
    }

    public static function refusals(): array
    {
        return [
            'missing time' => [['date' => '2026-12-23'], null, 400, 'New date and time are required'],
            'blackout date' => [['date' => '2026-12-25', 'time' => '10:00'], null, 400, 'Requested date is a blackout date'],
            'unknown job' => [['date' => '2026-12-23', 'time' => '10:00'], false, 404, 'Booking not found'],
            'completed job' => [['date' => '2026-12-23', 'time' => '10:00'], 'completed', 400, 'Cannot reschedule a completed booking'],
            'inside notice period' => [['date' => '2026-12-23', 'time' => '10:00'], 'soon', 400, 'Minimum notice period required to reschedule booking'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
    public function test_reschedule_refusals(array $body, string|false|null $job, int $status, string $error): void
    {
        putenv('BOOKING_BLACKOUT_DATES=2026-12-24, 2026-12-25');
        $this->job(match ($job) {
            false, null => null,
            'soon' => (object) ['id' => self::JOB, 'status' => 'scheduled', 'scheduled_start' => '2026-12-18 09:00:00'],
            default => (object) ['id' => self::JOB, 'status' => $job, 'scheduled_start' => null],
        });
        $response = (new BookingController())->reschedule(Request::create('/', 'POST', $body), self::JOB);
        $this->assertSame([$status, ['error' => $error]], [$response->getStatusCode(), $response->getData(true)]);
        $this->assertSame([], $this->statements);
    }

    public function test_cancel_marks_the_job_cancelled(): void
    {
        $this->job((object) ['id' => self::JOB, 'status' => 'draft', 'scheduled_start' => null]);
        $this->assertSame(['id' => self::JOB, 'status' => 'cancelled', 'cancelled' => true], (new BookingController())->cancel(Request::create('/', 'POST'), self::JOB)->getData(true));
        $this->assertStringContainsString("SET status = 'cancelled'", $this->statements[0][0]);
    }

    public function test_cancel_refusals(): void
    {
        $controller = new BookingController();
        $this->job(null);
        $this->assertSame(404, $controller->cancel(Request::create('/', 'POST'), self::JOB)->getStatusCode());
    }

    public function test_cancel_refuses_final_and_imminent_jobs(): void
    {
        $this->job((object) ['id' => self::JOB, 'status' => 'invoiced', 'scheduled_start' => null]);
        $this->assertSame(['error' => 'Cannot cancel a invoiced booking'], (new BookingController())->cancel(Request::create('/', 'POST'), self::JOB)->getData(true));
    }

    public function test_cancel_honours_the_configured_notice_period(): void
    {
        putenv('BOOKING_MIN_NOTICE_HOURS=2');
        $this->job((object) ['id' => self::JOB, 'status' => 'scheduled', 'scheduled_start' => '2026-12-17 13:00:00']);
        $this->assertSame(['error' => 'Minimum notice period required to cancel booking'], (new BookingController())->cancel(Request::create('/', 'POST'), self::JOB)->getData(true));
        $this->assertSame([], $this->statements);
    }
}
