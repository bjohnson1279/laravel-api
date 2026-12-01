<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class BookingController extends Controller
{
    public function slots(Request $request)
    {
        $date = $request->query('date');
        $slots = ["08:00", "10:00", "12:00", "14:00"];
        $existingJobs = [];
        $capacity = 1;

        if ($date) {
            try {
                $dayStart = Carbon::parse("{$date} 00:00:00");
                $dayEnd = $dayStart->copy()->addDay();
                $existingJobs = DB::select(
                    "SELECT scheduled_start, scheduled_end FROM jobs WHERE status <> 'cancelled' AND scheduled_start < ? AND scheduled_end > ?",
                    [$dayEnd, $dayStart]
                ) ?: [];
                $techRow = DB::selectOne("SELECT COUNT(*) AS cnt FROM technicians WHERE status <> 'off_duty'");
                if ($techRow && isset($techRow->cnt) && (int) $techRow->cnt > 0) {
                    $capacity = (int) $techRow->cnt;
                }
            } catch (\Throwable $e) {
                $existingJobs = [];
                $capacity = 1;
            }
        }

        $result = array_map(function ($t) use ($date, $existingJobs, $capacity) {
            if (!$date || empty($existingJobs)) {
                return ["time" => $t, "available" => true];
            }
            $slotStart = Carbon::parse("{$date} {$t}:00");
            $slotEnd = $slotStart->copy()->addHours(2);
            $overlapping = 0;
            foreach ($existingJobs as $job) {
                $jStart = Carbon::parse($job->scheduled_start);
                $jEnd = $job->scheduled_end ? Carbon::parse($job->scheduled_end) : $jStart->copy()->addHours(2);
                if ($jStart->lt($slotEnd) && $jEnd->gt($slotStart)) {
                    $overlapping++;
                }
            }
            return ["time" => $t, "available" => $overlapping < $capacity];
        }, $slots);

        return response()->json($result);
    }

    public function store(Request $request)
    {
        $startDt = Carbon::parse("{$request->date} {$request->time}");
        $endDt = $startDt->copy()->addHours(2);

        $isRepeat = false;
        try {
            $repeatRow = DB::selectOne(
                "SELECT (EXISTS (SELECT 1 FROM jobs WHERE tenant_id = ? AND customer_id = ? AND status IN ('completed', 'invoiced')) OR EXISTS (SELECT 1 FROM service_contracts WHERE tenant_id = ? AND customer_id = ? AND status = 'active')) AS is_repeat",
                [$request->tenantId, $request->customerId, $request->tenantId, $request->customerId]
            );
            $isRepeat = (bool) ($repeatRow->is_repeat ?? false);
        } catch (\Throwable $e) {
            $isRepeat = false;
        }

        $jobStatus = $isRepeat ? 'scheduled' : 'draft';

        DB::statement('
            INSERT INTO jobs (id, tenant_id, customer_id, property_id, status, scheduled_start, scheduled_end, created_at, updated_at)
            VALUES (gen_random_uuid(), ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ', [
            $request->tenantId,
            $request->customerId,
            $request->propertyId,
            $jobStatus,
            $startDt,
            $endDt
        ]);

        return response()->json([
            'status' => 'booked',
            'jobStatus' => $jobStatus,
            'autoApproved' => $isRepeat,
        ], 201);
    }
}
