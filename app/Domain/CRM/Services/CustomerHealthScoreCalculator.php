<?php

namespace App\Domain\CRM\Services;

use App\Domain\CRM\ValueObjects\HealthScore;

final class CustomerHealthScoreCalculator
{
    public static function calculate(
        int $unpaidInvoicesCount,
        bool $hasActiveContract,
        bool $hasRecentContact,
        ?float $monthsSinceLastJob
    ): HealthScore {
        $score = 100;
        $factors = [];

        // 1. Unpaid invoices penalty (max 45 points)
        if ($unpaidInvoicesCount > 0) {
            $deduction = min($unpaidInvoicesCount * 15, 45);
            $score -= $deduction;
            $factors['unpaidInvoices'] = ['count' => $unpaidInvoicesCount, 'deduction' => $deduction];
        }

        // 2. Active contract retention
        if (!$hasActiveContract) {
            $score -= 20;
            $factors['activeContract'] = ['hasContract' => false, 'deduction' => 20];
        } else {
            $factors['activeContract'] = ['hasContract' => true, 'bonus' => 0];
        }

        // 3. Service visit recency
        if ($monthsSinceLastJob !== null) {
            if ($monthsSinceLastJob > 12) {
                $score -= 30;
                $factors['serviceInactivity'] = ['months' => (int)round($monthsSinceLastJob), 'deduction' => 30];
            } elseif ($monthsSinceLastJob > 6) {
                $score -= 15;
                $factors['serviceInactivity'] = ['months' => (int)round($monthsSinceLastJob), 'deduction' => 15];
            }
        } else {
            $score -= 10;
            $factors['serviceInactivity'] = ['reason' => 'no_completed_service_visits', 'deduction' => 10];
        }

        // 4. Communication engagement bonus
        if ($hasRecentContact) {
            $score = min(100, $score + 10);
            $factors['recentContact'] = ['withinDays' => 30, 'bonus' => 10];
        }

        return new HealthScore($score, $factors);
    }
}
