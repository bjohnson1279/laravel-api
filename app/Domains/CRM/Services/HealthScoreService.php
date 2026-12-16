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

            // Check latest NPS survey response (Feature #20)
            if (class_exists(\Illuminate\Support\Facades\DB::class) && method_exists(\Illuminate\Support\Facades\DB::class, 'selectOne')) {
                try {
                    $npsRow = \Illuminate\Support\Facades\DB::selectOne(
                        'SELECT sr.nps_score FROM survey_responses sr JOIN surveys s ON s.id = sr.survey_id WHERE s.customer_id = ? ORDER BY sr.responded_at DESC LIMIT 1',
                        [$customer->id]
                    );
                    if ($npsRow && isset($npsRow->nps_score) && is_numeric($npsRow->nps_score)) {
                        $nps = (int) $npsRow->nps_score;
                        $adjustment = $nps <= 6 ? -20 : ($nps <= 8 ? -5 : 5);
                        $category = $nps <= 6 ? 'detractor' : ($nps <= 8 ? 'passive' : 'promoter');
                        $score += $adjustment;
                        $factors['nps'] = ['score' => $nps, 'category' => $category, 'adjustment' => $adjustment];
                    }
                } catch (\Throwable $e) {
                    // Preserve score calculation when survey tables are unavailable in lightweight mocks
                }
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
}
