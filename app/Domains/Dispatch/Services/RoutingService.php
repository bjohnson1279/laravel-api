<?php

namespace App\Domains\Dispatch\Services;

use Illuminate\Support\Facades\Http;

class RoutingService
{
    protected $osrmBaseUrl;

    public function __construct()
    {
        $this->osrmBaseUrl = env('OSRM_BASE_URL', 'http://router.project-osrm.org');
    }

    public function optimizeRoute(array $coordinates)
    {
        $coordsString = collect($coordinates)->map(function ($c) {
            return "{$c[0]},{$c[1]}";
        })->implode(';');

        $url = "{$this->osrmBaseUrl}/trip/v1/driving/{$coordsString}?source=first&destination=last&roundtrip=false";

        $response = Http::get($url);
        if ($response->failed()) {
            throw new \Exception("OSRM API error: " . $response->status());
        }

        $data = $response->json();
        
        if ($data['code'] !== 'Ok') {
            throw new \Exception("OSRM routing failed: " . $data['code']);
        }

        $waypoints = collect($data['waypoints'])->sortBy('waypoint_index')->values()->all();
        $trip = $data['trips'][0];

        return [
            'success' => true,
            'sequence' => $waypoints,
            'duration' => $trip['duration'],
            'distance' => $trip['distance'],
            'geometry' => $trip['geometry']
        ];
    }
}
