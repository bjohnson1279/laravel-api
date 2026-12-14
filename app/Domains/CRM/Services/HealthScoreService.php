<?php

namespace App\Domains\CRM\Services;

use App\Models\Customer;
use App\Models\CustomerHealthScore;
use Carbon\Carbon;

class HealthScoreService
{
    public function calculateForAllCustomers()
    {
        $customers = Customer::with(['contracts' => function($q) {
            $q->where('status', 'active');
        }, 'contactLogs' => function($q) {
            $q->orderBy('chronological_timestamp', 'desc')->take(1);
        }])->get();

        foreach ($customers as $customer) {
            $score = 50;
            $factors = [];

            // Check active contracts
            $hasActiveContract = $customer->contracts->isNotEmpty();
            if ($hasActiveContract) {
                $score += 30;
            }
            $factors['has_active_contract'] = $hasActiveContract;

            // Check recent contact
            $hasRecentContact = false;
            $latestContact = $customer->contactLogs->first();
            if ($latestContact && $latestContact->chronological_timestamp) {
                $contactTime = Carbon::parse($latestContact->chronological_timestamp);
                if ($contactTime->diffInDays(Carbon::now()) <= 30) {
                    $hasRecentContact = true;
                }
            }
            if ($hasRecentContact) {
                $score += 20;
            }
            $factors['has_recent_contact'] = $hasRecentContact;

            // Customer sentiment (Feature #20): latest NPS answer in the last year
            $nps = $this->npsSignal((string) $customer->id);
            if ($nps) {
                $score += $nps['adjustment'];
                $factors['nps'] = $nps;
            }

            // Bound score between 0 and 100
            $score = max(0, min(100, $score));

            if ($score < 40) {
                $riskLevel = "High";
            } elseif ($score <= 70) {
                $riskLevel = "Medium";
            } else {
                $riskLevel = "Low";
            }

            CustomerHealthScore::updateOrCreate(
                ['customer_id' => $customer->id],
                [
                    'score' => $score,
                    'risk_level' => $riskLevel,
                    'factors' => $factors,
                    'calculated_at' => Carbon::now()
                ]
            );
        }
    }

    protected function npsSignal(string $customerId): ?array
    {
        return PostServiceSurvey::npsSignal($customerId);
    }
}
