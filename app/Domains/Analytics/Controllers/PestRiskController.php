<?php

namespace App\Domains\Analytics\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ChemicalApplicationLog;
use App\Models\Job;
use App\Models\Property;
use App\Models\PropertyPestRiskScore;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Domains\Analytics\Services\ClimateService;

class PestRiskController extends Controller
{
    /**
     * Determine seasonal vector based on calendar month
     */
    private function getSeasonalVector(int $month): array
    {
        if ($month >= 3 && $month <= 5) {
            return ['vector' => 'SPRING_EMERGENCE', 'factor' => 1.25];
        } elseif ($month >= 6 && $month <= 8) {
            return ['vector' => 'SUMMER_PEAK', 'factor' => 1.35];
        } elseif ($month >= 9 && $month <= 11) {
            return ['vector' => 'FALL_NESTING', 'factor' => 1.10];
        } else {
            return ['vector' => 'WINTER_DORMANCY', 'factor' => 0.75];
        }
    }

    /**
     * Calculate and persist pest risk prediction for a property
     */
    public function calculatePropertyRisk(string $propertyId, ?string $tenantId = null): array
    {
        $tenantId = $tenantId ?: '3fa85f64-5717-4562-b3fc-2c963f66afa6';

        $property = Property::find($propertyId);
        if (!$property) {
            abort(404, "Property {$propertyId} not found");
        }

        // 1. Find latest chemical application log for jobs at this property
        $latestLog = ChemicalApplicationLog::query()
            ->join('jobs', 'chemical_application_logs.job_id', '=', 'jobs.id')
            ->where('jobs.property_id', $propertyId)
            ->orderBy('chemical_application_logs.applied_at', 'desc')
            ->select('chemical_application_logs.*')
            ->first();

        $now = Carbon::now();
        $daysSinceTreatment = 90;
        $chemicalName = 'None logged (unprotected)';

        if ($latestLog && $latestLog->applied_at) {
            $appliedAt = Carbon::parse($latestLog->applied_at);
            // Carbon 3 returns a signed float here; count whole days elapsed since treatment.
            $daysSinceTreatment = max(1, (int) floor($appliedAt->diffInDays($now)));
            if ($latestLog->chemical_name) {
                $chemicalName = $latestLog->chemical_name;
            }
        }

        // 2. Chemical decay factor (half-life residual model)
        if ($daysSinceTreatment <= 25) {
            $chemicalDecayFactor = 0.35;
        } elseif ($daysSinceTreatment <= 50) {
            $chemicalDecayFactor = 0.70;
        } elseif ($daysSinceTreatment <= 75) {
            $chemicalDecayFactor = 1.20;
        } else {
            $chemicalDecayFactor = 1.55;
        }

        $lat = $property->lat ? (float) $property->lat : 39.7817;
        $lng = $property->lng ? (float) $property->lng : -89.6501;

        // 3. Live Climate API integration & Seasonal vector
        $currentMonth = $now->month;
        $seasonal = $this->getSeasonalVector($currentMonth);
        $seasonalVector = $seasonal['vector'];
        $seasonalFactor = $seasonal['factor'];

        $climate = ClimateService::getClimateData($lat, $lng);

        $weatherFactor = $seasonalFactor;
        $weatherSummary = sprintf(
            "Live Climate (%s): %.1f°F, %.0f%% humidity, %s",
            $climate['source'],
            $climate['temperature'],
            $climate['relativeHumidity'],
            $climate['conditionSummary']
        );

        if ($climate['relativeHumidity'] >= 70) {
            $weatherFactor *= 1.18;
            $weatherSummary .= ' | High humidity accelerating pest emergence';
        } elseif ($climate['relativeHumidity'] <= 35) {
            $weatherFactor *= 1.05;
            $weatherSummary .= ' | Low humidity driving pests to indoor water sources';
        }

        if ($climate['temperature'] >= 85) {
            $weatherFactor *= 1.22;
            $weatherSummary .= ' | High heat index driving subterranean swarming';
        } elseif ($climate['temperature'] <= 50) {
            $weatherFactor *= 1.15;
            $weatherSummary .= ' | Low outdoor temp driving rodent/roach intrusion';
        } else {
            $weatherFactor *= 1.10;
        }

        if ($climate['precipitation'] >= 0.20) {
            $chemicalDecayFactor *= 1.25;
            $weatherSummary .= sprintf(" | Rainfall (%.2f in) degrading exterior barrier", $climate['precipitation']);
        }

        // 4. Target pest & severity
        $primaryTargetPest = 'Carpenter Ants';
        $pestBaseRisk = 35;

        if ($latestLog && is_array($latestLog->target_pests) && count($latestLog->target_pests) > 0) {
            $primaryTargetPest = (string) $latestLog->target_pests[0];
        }

        $pestUpper = strtoupper($primaryTargetPest);
        if (str_contains($pestUpper, 'TERMITE')) {
            $pestBaseRisk = 48;
            $primaryTargetPest = 'Subterranean Termites';
        } elseif (str_contains($pestUpper, 'ROACH') || str_contains($pestUpper, 'COCKROACH')) {
            $pestBaseRisk = 38;
            $primaryTargetPest = 'German Cockroaches';
        } elseif (str_contains($pestUpper, 'RODENT') || str_contains($pestUpper, 'MOUSE') || str_contains($pestUpper, 'RAT')) {
            $pestBaseRisk = 42;
            $primaryTargetPest = 'Rodents (Mice/Rats)';
        } elseif (str_contains($pestUpper, 'WASP') || str_contains($pestUpper, 'HORNET')) {
            $pestBaseRisk = 30;
            $primaryTargetPest = 'Paper Wasps';
        }

        // 5. Overall risk score (15 - 98)
        $rawScore = $pestBaseRisk * $chemicalDecayFactor * $weatherFactor;
        $overallRiskScore = min(98, max(15, (int) round($rawScore)));

        $resurgenceProbability = min(99.0, round($overallRiskScore * 0.94, 2));
        $daysToProjectedResurgence = max(4, (int) round((100 - $overallRiskScore) * 0.55));

        if ($overallRiskScore >= 85) {
            $riskLevel = 'CRITICAL';
        } elseif ($overallRiskScore >= 70) {
            $riskLevel = 'HIGH';
        } elseif ($overallRiskScore >= 40) {
            $riskLevel = 'MEDIUM';
        } else {
            $riskLevel = 'LOW';
        }

        if ($overallRiskScore >= 70) {
            $recommendedTreatment = "Immediate Exterior Perimeter Barrier Re-Application ({$chemicalName}) with crawlspace/void dusting.";
        } else {
            $recommendedTreatment = "Routine preventative perimeter booster within the next {$daysToProjectedResurgence} days.";
        }

        if (str_contains($pestUpper, 'TERMITE')) {
            $upsellRecommendation = 'Annual Termite Bait Station Monitoring & Sub-Slab Moisture Barrier Installation.';
        } else {
            $upsellRecommendation = 'Quarterly Interior/Exterior Pest Defense Bundle with Rodent Bait Station Upgrade.';
        }

        // Persist score
        PropertyPestRiskScore::create([
            'tenant_id' => $tenantId,
            'property_id' => $propertyId,
            'overall_risk_score' => $overallRiskScore,
            'risk_level' => $riskLevel,
            'primary_target_pest' => $primaryTargetPest,
            'resurgence_probability' => $resurgenceProbability,
            'days_to_projected_resurgence' => $daysToProjectedResurgence,
            'weather_risk_factor' => round($weatherFactor, 2),
            'chemical_decay_factor' => round($chemicalDecayFactor, 2),
            'seasonal_vector' => $seasonalVector,
            'recommended_treatment' => $recommendedTreatment,
            'upsell_recommendation' => $upsellRecommendation,
            'calculated_at' => $now,
        ]);

        return [
            'propertyId' => (string) $property->id,
            'address' => $property->address,
            'lat' => $lat,
            'lng' => $lng,
            'overallRiskScore' => $overallRiskScore,
            'riskLevel' => $riskLevel,
            'primaryTargetPest' => $primaryTargetPest,
            'resurgenceProbability' => $resurgenceProbability,
            'daysToProjectedResurgence' => $daysToProjectedResurgence,
            'weatherRiskFactor' => round($weatherFactor, 2),
            'chemicalDecayFactor' => round($chemicalDecayFactor, 2),
            'seasonalVector' => $seasonalVector,
            'recommendedTreatment' => $recommendedTreatment,
            'upsellRecommendation' => $upsellRecommendation,
            'factors' => [
                'daysSinceLastTreatment' => $daysSinceTreatment,
                'lastChemicalUsed' => $chemicalName,
                'weatherConditionSummary' => $weatherSummary,
                'propertyVulnerability' => 'Standard perimeter',
                'temperature' => $climate['temperature'],
                'humidity' => $climate['relativeHumidity'],
                'precipitation' => $climate['precipitation'],
                'windSpeed' => $climate['windSpeed'],
                'climateSource' => $climate['source'],
            ],
        ];
    }

    /**
     * GET /api/v1/analytics/pest-risk/climate
     */
    public function getClimate(Request $request): JsonResponse
    {
        $lat = $request->query('lat') !== null ? (float) $request->query('lat') : 39.7817;
        $lng = $request->query('lng') !== null ? (float) $request->query('lng') : -89.6501;

        $climate = ClimateService::getClimateData($lat, $lng);
        return response()->json($climate);
    }

    /**
     * GET /api/v1/analytics/pest-risk/{propertyId}
     */
    public function getPropertyRisk(Request $request, string $propertyId): JsonResponse
    {
        $tenantId = $request->header('X-Tenant-Id', '3fa85f64-5717-4562-b3fc-2c963f66afa6');
        $prediction = $this->calculatePropertyRisk($propertyId, $tenantId);
        return response()->json($prediction);
    }

    /**
     * GET /api/v1/analytics/pest-risk/heatmap
     */
    public function getHeatmap(Request $request): JsonResponse
    {
        $tenantId = $request->header('X-Tenant-Id', '3fa85f64-5717-4562-b3fc-2c963f66afa6');
        $properties = Property::limit(100)->get();

        $points = [];
        foreach ($properties as $idx => $property) {
            $latestScore = PropertyPestRiskScore::where('property_id', $property->id)
                ->orderBy('calculated_at', 'desc')
                ->first();

            if (!$latestScore) {
                $calc = $this->calculatePropertyRisk($property->id, $tenantId);
                $points[] = [
                    'propertyId' => (string) $property->id,
                    'address' => $property->address,
                    'lat' => $calc['lat'] ?: (39.7817 + ($idx * 0.002)),
                    'lng' => $calc['lng'] ?: (-89.6501 + ($idx * 0.002)),
                    'overallRiskScore' => $calc['overallRiskScore'],
                    'riskLevel' => $calc['riskLevel'],
                    'primaryTargetPest' => $calc['primaryTargetPest'],
                    'resurgenceProbability' => $calc['resurgenceProbability'],
                    'daysToProjectedResurgence' => $calc['daysToProjectedResurgence'],
                    'recommendedTreatment' => $calc['recommendedTreatment'],
                    'upsellRecommendation' => $calc['upsellRecommendation'],
                ];
            } else {
                $lat = $property->lat ? (float) $property->lat : (39.7817 + ($idx * 0.002));
                $lng = $property->lng ? (float) $property->lng : (-89.6501 + ($idx * 0.002));
                $points[] = [
                    'propertyId' => (string) $property->id,
                    'address' => $property->address,
                    'lat' => $lat,
                    'lng' => $lng,
                    'overallRiskScore' => $latestScore->overall_risk_score,
                    'riskLevel' => $latestScore->risk_level,
                    'primaryTargetPest' => $latestScore->primary_target_pest,
                    'resurgenceProbability' => (float) $latestScore->resurgence_probability,
                    'daysToProjectedResurgence' => $latestScore->days_to_projected_resurgence,
                    'recommendedTreatment' => $latestScore->recommended_treatment,
                    'upsellRecommendation' => $latestScore->upsell_recommendation,
                ];
            }
        }

        return response()->json($points);
    }

    /**
     * POST /api/v1/analytics/pest-risk/recalculate
     */
    public function recalculate(Request $request): JsonResponse
    {
        $heatmapResponse = $this->getHeatmap($request);
        $records = $heatmapResponse->getData(true);
        return response()->json([
            'success' => true,
            'count' => count($records),
            'records' => $records,
        ]);
    }
}
