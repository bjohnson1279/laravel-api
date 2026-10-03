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
        $result = array_map(fn($t) => ["time" => $t, "available" => true], $slots);
        return response()->json($result);
    }

    public function store(Request $request)
    {
        $startDt = Carbon::parse("{$request->date} {$request->time}");
        $endDt = $startDt->copy()->addHours(2);
        
        DB::statement('
            INSERT INTO "Job" (id, tenant_id, customer_id, property_id, status, scheduled_start, scheduled_end, created_at, updated_at)
            VALUES (gen_random_uuid(), ?, ?, ?, \'scheduled\', ?, ?, NOW(), NOW())
        ', [
            $request->tenantId,
            $request->customerId,
            $request->propertyId,
            $startDt,
            $endDt
        ]);
        
        return response()->json(['status' => 'booked'], 201);
    }
}
