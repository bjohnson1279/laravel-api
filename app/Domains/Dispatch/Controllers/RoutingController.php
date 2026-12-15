<?php

namespace App\Domains\Dispatch\Controllers;

use App\Domains\Dispatch\Services\RoutingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/v1/routing/optimize: order a technician's stops with the OSRM trip service (same contract as Express). */
class RoutingController extends Controller
{
    public const MAX_STOPS = 100;

    public function __construct(private ?RoutingService $routing = null)
    {
    }

    public static function validCoordinates(mixed $coordinates): bool
    {
        if (!is_array($coordinates) || !array_is_list($coordinates)) return false;
        if (count($coordinates) < 2 || count($coordinates) > self::MAX_STOPS) return false;
        foreach ($coordinates as $pair) {
            if (!is_array($pair) || !array_is_list($pair) || count($pair) !== 2) return false;
            [$lng, $lat] = $pair;
            if (!(is_int($lng) || is_float($lng)) || !(is_int($lat) || is_float($lat))) return false;
            if ($lng < -180 || $lng > 180 || $lat < -90 || $lat > 90) return false;
        }
        return true;
    }

    public function optimize(Request $request): JsonResponse
    {
        $coordinates = $request->json('coordinates');
        if (!self::validCoordinates($coordinates)) {
            return response()->json(['error' => 'Coordinates array required: 2 to '.self::MAX_STOPS.' [longitude, latitude] pairs'], 400);
        }
        try {
            return response()->json(($this->routing ?? new RoutingService())->optimizeRoute($coordinates));
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['error' => 'Route optimization is unavailable'], 502);
        }
    }
}
