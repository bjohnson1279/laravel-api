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
        [$tenant,$actor]=(new \App\Domains\CRM\Controllers\CallbackController())->actor($request);
        try {
            $row=\Illuminate\Support\Facades\DB::selectOne('SELECT dashboard_summary(CAST(? AS uuid),CAST(? AS uuid)) AS result',[$tenant,$actor]);
            return response()->json(json_decode($row->result,true),200,['Cache-Control'=>'no-store']);
        } catch (\Illuminate\Database\QueryException $e) {
            $status=['P0401'=>401,'P0403'=>403][$e->errorInfo[0]??'']??500;
            return response()->json(['error'=>'Dashboard unavailable'],$status);
        }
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
        } elseif ($type === 'churn') {
            $scores = \App\Models\CustomerHealthScore::all();
            foreach ($scores as $s) {
                $data[] = [
                    'Customer' => $s->customer_id,
                    'Score' => $s->score,
                    'RiskLevel' => $s->risk_level,
                    'CalculatedAt' => (string)$s->calculated_at,
                ];
            }
        } elseif ($type === 'territory') {
            $territories = \App\Models\SalesTerritory::all();
            foreach ($territories as $t) {
                $data[] = [
                    'Territory' => $t->name,
                    'Active' => (bool)$t->is_active,
                    'QuotaTarget' => $t->quota_target ?? 0,
                ];
            }
        } else {
            return response()->json(['error' => 'Unsupported report type. Use revenue, productivity, chemicals, churn, or territory.'], 400);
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

    public function auditLogs(Request $request)
    {
        $tenantId = $request->attributes->get('tenant_id')
            ?? ($request->user()?->tenant_id ?? null);
        if (!$tenantId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $limit = max(1, min((int) $request->query('limit', 50), 200));
        $conditions = ['tenant_id = ?'];
        $bindings = [(string) $tenantId];

        $entityType = $request->query('entityType');
        if ($entityType) {
            $conditions[] = 'LOWER(entity_type) = LOWER(?)';
            $bindings[] = (string) $entityType;
        }

        $entityId = $request->query('entityId');
        if ($entityId) {
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string) $entityId)) {
                return response()->json(['error' => 'Invalid entityId format'], 400);
            }
            $conditions[] = 'entity_id = ?';
            $bindings[] = (string) $entityId;
        }

        $bindings[] = $limit;
        $sql = 'SELECT id, tenant_id, actor_id, actor_role, action, entity_type, entity_id, new_values, ip_address, user_agent, created_at '
            . 'FROM audit_logs WHERE ' . implode(' AND ', $conditions) . ' ORDER BY created_at DESC LIMIT ?';

        $rows = \Illuminate\Support\Facades\DB::select($sql, $bindings);
        $normalized = array_map(static function ($r) {
            $arr = (array) $r;
            $newValues = $arr['new_values'] ?? [];
            if (is_string($newValues)) {
                $decoded = json_decode($newValues, true);
                $newValues = is_array($decoded) ? $decoded : [];
            }
            return [
                'id' => $arr['id'] ?? null,
                'tenantId' => $arr['tenant_id'] ?? null,
                'actorId' => $arr['actor_id'] ?? null,
                'actorRole' => $arr['actor_role'] ?? null,
                'action' => $arr['action'] ?? null,
                'entityType' => $arr['entity_type'] ?? null,
                'entityId' => $arr['entity_id'] ?? null,
                'newValues' => $newValues,
                'ipAddress' => $arr['ip_address'] ?? null,
                'userAgent' => $arr['user_agent'] ?? null,
                'createdAt' => $arr['created_at'] ?? null,
            ];
        }, $rows);

        return response()->json($normalized);
    }
}
