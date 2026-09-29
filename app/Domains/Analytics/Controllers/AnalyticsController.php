<?php

namespace App\Domains\Analytics\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ServiceContract;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Job;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public function dashboard(Request $request)
    {
        $contracts = ServiceContract::where('status', 'active')->get();
        
        $mrr = 0;
        foreach ($contracts as $c) {
            $amt = (float)($c->recurringAmount ?? 0);
            switch ($c->cadence) {
                case 'MONTHLY': $mrr += $amt; break;
                case 'QUARTERLY': $mrr += ($amt / 3); break;
                case 'SEMI_ANNUALLY': $mrr += ($amt / 6); break;
                case 'ANNUALLY': $mrr += ($amt / 12); break;
                case 'BI_MONTHLY': $mrr += ($amt / 2); break;
            }
        }

        $commissions = Commission::with('salesRep')->get();
        $totalCommissions = $commissions->sum('amount');

        $invoices = Invoice::all();
        $totalRevenue = $invoices->where('status', 'paid')->sum('totalAmount');

        $completedJobs = Job::where('status', 'completed')
            ->with('technician.user')
            ->get();
            
        $techLeaderboard = [];
        foreach ($completedJobs as $job) {
            if ($job->technician && $job->technician->user) {
                $id = $job->technician->id;
                if (!isset($techLeaderboard[$id])) {
                    $techLeaderboard[$id] = ['name' => $job->technician->user->email, 'count' => 0];
                }
                $techLeaderboard[$id]['count']++;
            }
        }
        usort($techLeaderboard, fn($a, $b) => $b['count'] <=> $a['count']);

        $salesLeaderboard = [];
        foreach ($commissions as $c) {
            if ($c->salesRep) {
                $id = $c->salesRepId;
                if (!isset($salesLeaderboard[$id])) {
                    $salesLeaderboard[$id] = ['name' => $c->salesRep->email, 'revenue' => 0];
                }
                $salesLeaderboard[$id]['revenue'] += (float)$c->amount;
            }
        }
        usort($salesLeaderboard, fn($a, $b) => $b['revenue'] <=> $a['revenue']);

        return response()->json([
            'mrr' => $mrr,
            'arr' => $mrr * 12,
            'totalCommissions' => $totalCommissions,
            'totalRevenue' => $totalRevenue,
            'activeContractsCount' => $contracts->count(),
            'techLeaderboard' => array_slice($techLeaderboard, 0, 5),
            'salesLeaderboard' => array_slice($salesLeaderboard, 0, 5)
        ]);
    }
}
