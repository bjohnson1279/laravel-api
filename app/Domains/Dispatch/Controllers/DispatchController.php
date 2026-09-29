<?php

namespace App\Domains\Dispatch\Controllers;

use App\Models\Job;
use App\Models\Technician;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class DispatchController extends Controller
{
    private function getDistance($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 3958.8; // miles
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    private function geocodeProperty($propertyId)
    {
        $len = strlen($propertyId);
        return [
            'lat' => 34.0522 + ($len * 0.01),
            'lng' => -118.2437 - ($len * 0.01),
        ];
    }

    public function optimizeRoute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'job_ids' => 'required|array',
            'job_ids.*' => 'uuid',
            'start_lat' => 'nullable|numeric',
            'start_lng' => 'nullable|numeric',
        ]);

        $jobs = Job::whereIn('id', $validated['job_ids'])->get();

        if (empty($validated['start_lat']) || empty($validated['start_lng'])) {
            return response()->json($jobs);
        }

        $currentLocation = [
            'lat' => $validated['start_lat'],
            'lng' => $validated['start_lng'],
        ];

        $unvisited = $jobs->all();
        $route = [];

        while (!empty($unvisited)) {
            $nearestIdx = null;
            $minDistance = INF;
            $nearestKey = null;

            foreach ($unvisited as $key => $job) {
                $coords = $this->geocodeProperty($job->property_id);
                $dist = $this->getDistance(
                    $currentLocation['lat'],
                    $currentLocation['lng'],
                    $coords['lat'],
                    $coords['lng']
                );

                if ($dist < $minDistance) {
                    $minDistance = $dist;
                    $nearestIdx = $key;
                }
            }

            $nextJob = $unvisited[$nearestIdx];
            $route[] = $nextJob;

            $nextCoords = $this->geocodeProperty($nextJob->property_id);
            $currentLocation = [
                'lat' => $nextCoords['lat'],
                'lng' => $nextCoords['lng']
            ];

            unset($unvisited[$nearestIdx]);
        }

        return response()->json($route);
    }

    public function emergencyDispatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'property_id' => 'required|uuid',
            'job_id' => 'required|uuid',
        ]);

        $propCoords = $this->geocodeProperty($validated['property_id']);

        $technicians = Technician::where('status', 'available')->get();
        
        $nearestTech = null;
        $minDistance = INF;

        foreach ($technicians as $tech) {
            if ($tech->current_location_lat && $tech->current_location_lng) {
                $dist = $this->getDistance(
                    $propCoords['lat'],
                    $propCoords['lng'],
                    (float) $tech->current_location_lat,
                    (float) $tech->current_location_lng
                );

                if ($dist < $minDistance) {
                    $minDistance = $dist;
                    $nearestTech = $tech;
                }
            }
        }

        if (!$nearestTech) {
            return response()->json(['error' => 'No available technicians found nearby'], 404);
        }

        $job = Job::findOrFail($validated['job_id']);
        $job->technician_id = $nearestTech->id;
        $job->status = 'scheduled';
        $job->save();

        return response()->json([
            'message' => "Emergency dispatch assigned to " . $nearestTech->id,
            'technician_id' => $nearestTech->id,
            'job_id' => $job->id,
            'distance' => $minDistance,
        ]);
    }

    public function autoSchedule(Request $request) {
        $unassignedJobs = \Illuminate\Support\Facades\DB::table('jobs')->whereNull('technician_id')->where('status', 'draft')->get();
        $techs = \Illuminate\Support\Facades\DB::table('technicians')->where('status', 'available')->get();
        $schedule = [];
        foreach ($unassignedJobs as $idx => $job) {
            $tech_id = count($techs) > 0 ? $techs[$idx % count($techs)]->id : null;
            $schedule[] = ['jobId' => $job->id, 'technicianId' => $tech_id, 'estimatedDriveTimeMins' => 15];
        }
        return response()->json($schedule);
    }

    public function commitSchedule(Request $request) {
        $schedule = $request->input('schedule', []);
        foreach ($schedule as $item) {
            if (!empty($item['technicianId'])) {
                \Illuminate\Support\Facades\DB::table('jobs')
                    ->where('id', $item['jobId'])
                    ->update(['technician_id' => $item['technicianId'], 'status' => 'scheduled']);
            }
        }
        return response()->json(['success' => true]);
    }
}
