<?php

namespace App\Domains\Dispatch\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Technician;
use App\Models\Job;
use Illuminate\Http\Request;

class TechnicianController extends Controller
{
    public function index(Request $request)
    {
        $techs = Technician::with('user')->get();
        return response()->json($techs);
    }

    public function schedule($id)
    {
        $jobs = Job::with(['customer', 'property'])
            ->where('technicianId', $id)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->orderBy('scheduledStart', 'asc')
            ->get();
            
        return response()->json($jobs);
    }

    public function updateLocation(Request $request, $id)
    {
        $tech = Technician::findOrFail($id);
        $tech->update([
            'currentLocationLat' => $request->lat,
            'currentLocationLng' => $request->lng,
        ]);
        
        \App\Services\EventBus::broadcastEvent('technician_location_updated', $tech->toArray());

        return response()->json($tech);
    }
}
