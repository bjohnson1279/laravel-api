<?php

namespace App\Domains\Analytics\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class ClimateService
{
    private const CACHE_TTL_SECONDS = 1800; // 30 minutes

    /**
     * Map WMO code to human-readable weather description
     */
    public static function getWeatherDescription(int $code): string
    {
        if ($code === 0) return 'Clear Sky';
        if ($code === 1) return 'Mainly Clear';
        if ($code === 2) return 'Partly Cloudy';
        if ($code === 3) return 'Overcast';
        if ($code >= 45 && $code <= 48) return 'Fog / Deposition Fog';
        if ($code >= 51 && $code <= 55) return 'Drizzle';
        if ($code >= 61 && $code <= 65) return 'Rain (Sustained)';
        if ($code >= 71 && $code <= 77) return 'Snow / Freezing Precipitation';
        if ($code >= 80 && $code <= 82) return 'Rain Showers';
        if ($code >= 95 && $code <= 99) return 'Thunderstorm';
        return 'Ambient Weather';
    }

    /**
     * Generate dynamic pest activity impact description based on climate metrics
     */
    public static function evaluatePestImpact(float $temp, float $humidity, float $rain, float $wind): string
    {
        $notes = [];

        if ($temp >= 85) {
            $notes[] = sprintf("Excessive heat (%.1f°F) forces subterranean termites, fire ants, and wasps into active swarming", $temp);
        } elseif ($temp <= 50) {
            $notes[] = sprintf("Low ambient temperature (%.1f°F) drives rodents and cockroaches to seek warmth and harborage indoors", $temp);
        } else {
            $notes[] = sprintf("Optimal temperature range (%.1f°F) supports aggressive surface foraging", $temp);
        }

        if ($humidity >= 70) {
            $notes[] = sprintf("High relative humidity (%.0f%%) accelerates spore/fungal growth and shortens pest reproductive cycles", $humidity);
        } elseif ($humidity <= 35) {
            $notes[] = sprintf("Low humidity (%.0f%%) triggers pest searches for indoor plumbing and structural moisture", $humidity);
        }

        if ($rain >= 0.25) {
            $notes[] = sprintf("Recent precipitation (%.2f in) degrades perimeter chemical barriers and saturates nesting burrows", $rain);
        }

        if ($wind >= 15) {
            $notes[] = sprintf("High winds (%.1f mph) limit flying pest dispersal and cause clustering at foundation wall bases", $wind);
        }

        return implode('. ', $notes) . '.';
    }

    /**
     * Fallback climate dataset for offline or failed requests
     */
    public static function getFallbackClimate(float $lat, float $lng): array
    {
        $month = (int)date('n');
        $baseTemp = 72.0;
        $baseHumidity = 55.0;

        if ($month >= 6 && $month <= 8) {
            $baseTemp = 86.0;
            $baseHumidity = 65.0;
        } elseif ($month === 12 || $month <= 2) {
            $baseTemp = 42.0;
            $baseHumidity = 45.0;
        }

        $cond = self::getWeatherDescription(1);
        $impact = self::evaluatePestImpact($baseTemp, $baseHumidity, 0.0, 6.0);

        return [
            'latitude' => round($lat, 3),
            'longitude' => round($lng, 3),
            'temperature' => $baseTemp,
            'temperatureUnit' => 'fahrenheit',
            'relativeHumidity' => $baseHumidity,
            'precipitation' => 0.0,
            'windSpeed' => 6.0,
            'weatherCode' => 1,
            'conditionSummary' => $cond,
            'pestActivityImpact' => $impact,
            'source' => 'offline-ambient-fallback',
            'cached' => false,
        ];
    }

    /**
     * Fetch real-time climate data from Open-Meteo API with caching and fallback
     */
    public static function getClimateData(float $lat, float $lng): array
    {
        $roundedLat = round($lat, 3);
        $roundedLng = round($lng, 3);
        $cacheKey = "climate_{$roundedLat}_{$roundedLng}";

        try {
            if (Cache::has($cacheKey)) {
                $cached = Cache::get($cacheKey);
                $cached['cached'] = true;
                return $cached;
            }
        } catch (\Throwable $e) {
            // cache driver fallback
        }

        $url = "https://api.open-meteo.com/v1/forecast?latitude={$roundedLat}&longitude={$roundedLng}"
            . "&current=temperature_2m,relative_humidity_2m,precipitation,wind_speed_10m,weather_code"
            . "&temperature_unit=fahrenheit&wind_speed_unit=mph&precipitation_unit=inch";

        try {
            $response = Http::timeout(3.5)->get($url);
            if ($response->successful()) {
                $data = $response->json();
                $current = $data['current'] ?? [];

                $temp = (float)($current['temperature_2m'] ?? 72.0);
                $humidity = (float)($current['relative_humidity_2m'] ?? 50.0);
                $precip = (float)($current['precipitation'] ?? 0.0);
                $wind = (float)($current['wind_speed_10m'] ?? 5.0);
                $code = (int)($current['weather_code'] ?? 0);

                $cond = self::getWeatherDescription($code);
                $impact = self::evaluatePestImpact($temp, $humidity, $precip, $wind);

                $result = [
                    'latitude' => $roundedLat,
                    'longitude' => $roundedLng,
                    'temperature' => $temp,
                    'temperatureUnit' => 'fahrenheit',
                    'relativeHumidity' => $humidity,
                    'precipitation' => $precip,
                    'windSpeed' => $wind,
                    'weatherCode' => $code,
                    'conditionSummary' => $cond,
                    'pestActivityImpact' => $impact,
                    'source' => 'open-meteo',
                    'cached' => false,
                ];

                try {
                    Cache::put($cacheKey, $result, self::CACHE_TTL_SECONDS);
                } catch (\Throwable $e) {}

                return $result;
            }
        } catch (\Throwable $e) {
            // fallback
        }

        return self::getFallbackClimate($roundedLat, $roundedLng);
    }
}
