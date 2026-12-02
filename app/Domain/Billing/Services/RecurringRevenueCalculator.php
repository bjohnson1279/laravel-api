<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\BillingCadence;
use App\Domain\Billing\ValueObjects\Money;

class RecurringRevenueCalculator
{
    /**
     * @param array<int, array{cadence: BillingCadence|string, recurringAmount: Money}> $contracts
     * @return array{mrr: Money, arr: Money, activeContractsCount: int}
     */
    public static function calculate(array $contracts, string $currency = 'USD'): array
    {
        $totalMrrCents = 0;

        foreach ($contracts as $contract) {
            $cadence = $contract['cadence'];
            if (is_string($cadence)) {
                $cadence = BillingCadence::tryFrom(strtoupper($cadence)) ?? BillingCadence::ONE_TIME;
            }
            $recurringAmount = $contract['recurringAmount'];
            $multiplier = $cadence->monthlyMultiplier();
            $totalMrrCents += (int) round($recurringAmount->amountInCents * $multiplier);
        }

        $mrr = Money::fromCents($totalMrrCents, $currency);
        $arr = $mrr->multiply(12);

        return [
            'mrr' => $mrr,
            'arr' => $arr,
            'activeContractsCount' => count($contracts),
        ];
    }
}
