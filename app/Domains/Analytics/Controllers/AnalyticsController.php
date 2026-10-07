<?php

namespace App\Domains\Analytics\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ServiceContract;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\Customer;
use Illuminate\Http\Request;
use Dompdf\Dompdf;
use Dompdf\Options;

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

    public function laborCosts(Request $request)
    {
        $jobs = Job::where('status', 'completed')
            ->whereNotNull('on_site_time_minutes')
            ->with('technician.user')
            ->get();

        $laborAnalytics = [];

        foreach ($jobs as $job) {
            if ($job->technician && $job->technician->user) {
                $id = $job->technician->id;
                if (!isset($laborAnalytics[$id])) {
                    $laborAnalytics[$id] = [
                        'technician' => $job->technician->user->email,
                        'totalOnSiteMinutes' => 0,
                        'totalDriveMinutes' => 0,
                        'jobsCount' => 0,
                    ];
                }
                $laborAnalytics[$id]['totalOnSiteMinutes'] += (int) $job->on_site_time_minutes;
                $laborAnalytics[$id]['totalDriveMinutes'] += (int) $job->drive_time_minutes;
                $laborAnalytics[$id]['jobsCount']++;
            }
        }

        return response()->json(array_values($laborAnalytics));
    }

    public function exportReport(Request $request)
    {
        $format = $request->query('format', 'csv');
        $type = $request->query('type', 'revenue');

        $data = [];
        if ($type === 'productivity') {
            $jobs = \App\Models\Job::with(['technician.user'])->where('status', 'completed')->get();
            $stats = [];
            foreach ($jobs as $job) {
                if ($job->technician && $job->technician->user) {
                    $email = $job->technician->user->email;
                    if (!isset($stats[$email])) {
                        $stats[$email] = ['Technician' => $email, 'Completed' => 0, 'TotalOnSiteMinutes' => 0];
                    }
                    $stats[$email]['Completed']++;
                    $stats[$email]['TotalOnSiteMinutes'] += (int) $job->on_site_time_minutes;
                }
            }
            $data = array_values($stats);
        } elseif ($type === 'revenue') {
            $invoices = \App\Models\Invoice::with(['job.customer'])->get();
            foreach ($invoices as $inv) {
                $data[] = [
                    'InvoiceID' => $inv->id,
                    'Status' => $inv->status,
                    'Customer' => ($inv->job && $inv->job->customer) ? $inv->job->customer->name : 'Unknown',
                    'Amount' => (float)$inv->totalAmount
                ];
            }
        } elseif ($type === 'chemicals') {
            $logs = \App\Models\ChemicalApplicationLog::with(['inventoryItem', 'job.customer'])->get();
            foreach ($logs as $log) {
                $data[] = [
                    'Chemical' => $log->inventoryItem ? $log->inventoryItem->name : $log->chemical_name,
                    'Quantity' => (float)$log->quantity_used,
                    'Unit' => $log->unit,
                    'Customer' => ($log->job && $log->job->customer) ? $log->job->customer->name : 'Unknown'
                ];
            }
        } else {
            return response()->json(['error' => 'Unsupported report type. Use revenue, productivity, or chemicals.'], 400);
        }
        
        if (empty($data)) {
            $data = [['Message' => 'No data available for this report type.']];
        }

        if ($format === 'csv') {
            $output = fopen('php://temp', 'r+');
            fputcsv($output, array_keys($data[0]));
            foreach ($data as $row) {
                fputcsv($output, $row);
            }
            rewind($output);
            $csv = stream_get_contents($output);
            fclose($output);

            return response($csv, 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => "attachment; filename=\"{$type}-report.csv\""
            ]);
        } elseif ($format === 'pdf') {
            $options = new Options();
            $options->set('defaultFont', 'Helvetica');
            $dompdf = new Dompdf($options);
            
            $html = "<h1>" . strtoupper($type) . " REPORT</h1><ul>";
            foreach ($data as $item) {
                $html .= "<li>" . implode(" | ", array_map(fn($k, $v) => "$k: $v", array_keys($item), $item)) . "</li>";
            }
            $html .= "</ul>";

            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            return response($dompdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$type}-report.pdf\""
            ]);
        }

        return response()->json(['error' => 'Unsupported format'], 400);
    }
}
