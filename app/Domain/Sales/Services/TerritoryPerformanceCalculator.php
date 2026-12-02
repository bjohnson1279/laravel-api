<?php

namespace App\Domain\Sales\Services;

use App\Domain\Billing\ValueObjects\Money;

final class TerritoryPerformanceCalculator
{
    public static function calculate(
        int $totalPins,
        int $pitched,
        int $sold,
        int $notHome,
        int $notInterested,
        int $dnkCount,
        ?Money $quotaTarget = null,
        ?Money $actualRevenue = null
    ): array {
        $tPins = max(0, $totalPins);
        $tPitched = max(0, $pitched);
        $tSold = max(0, $sold);
        $tNotHome = max(0, $notHome);
        $tNotInterested = max(0, $notInterested);
        $tDnk = max(0, $dnkCount);

        $conversionRate = $tPitched > 0 ? (int)round(($tSold / $tPitched) * 100) : 0;
        $penetrationRate = $tPins > 0 ? (int)round(($tSold / $tPins) * 100) : 0;

        $quotaAttainmentRate = 0;
        if ($quotaTarget && $quotaTarget->amountInCents > 0 && $actualRevenue) {
            $quotaAttainmentRate = (int)round(($actualRevenue->amountInCents / $quotaTarget->amountInCents) * 100);
        }

        return [
            'totalPins' => $tPins,
            'pitched' => $tPitched,
            'sold' => $tSold,
            'notHome' => $tNotHome,
            'notInterested' => $tNotInterested,
            'dnkCount' => $tDnk,
            'conversionRate' => $conversionRate,
            'penetrationRate' => $penetrationRate,
            'quotaAttainmentRate' => $quotaAttainmentRate,
        ];
    }
}
