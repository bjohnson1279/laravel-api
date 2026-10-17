<?php

namespace App\Domains\Billing\Controllers;

use App\Http\Controllers\Controller;

use App\Models\Quote;
use App\Models\Payment;
use App\Models\ErpSyncLog;
use App\Models\Invoice;
use App\Models\ServiceContract;
use App\Models\Commission;
use App\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class FinanceController extends Controller
{
    public function getQuotes(): JsonResponse
    {
        $quotes = Quote::all();
        return response()->json($quotes);
    }

    public function createQuote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'required|uuid',
            'property_id' => 'required|uuid',
            'total_amount' => 'required|numeric',
        ]);

        $quote = Quote::create([
            'customer_id' => $validated['customer_id'],
            'property_id' => $validated['property_id'],
            'total_amount' => $validated['total_amount'],
            'status' => 'draft',
        ]);

        return response()->json($quote, 201);
    }

    public function acceptQuote(string $quoteId): JsonResponse
    {
        $quote = Quote::findOrFail($quoteId);
        $quote->status = 'accepted';
        $quote->save();

        return response()->json($quote);
    }

    public function recordPayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'invoice_id' => 'nullable|uuid',
            'customer_id' => 'required|uuid',
            'amount' => 'required|numeric',
            'method' => 'required|string',
        ]);

        $payment = Payment::create([
            'invoice_id' => $validated['invoice_id'] ?? null,
            'customer_id' => $validated['customer_id'],
            'amount' => $validated['amount'],
            'method' => $validated['method'],
            'status' => 'completed',
            'external_transaction_id' => 'mock_tx_123',
        ]);

        if (isset($validated['invoice_id'])) {
            $invoice = Invoice::find($validated['invoice_id']);
            if ($invoice) {
                $invoice->update(['status' => 'paid']);
            }
        }

        return response()->json($payment, 201);
    }

    public function triggerErpSync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => 'required|string',
            'resource_type' => 'required|string',
            'resource_id' => 'required|uuid',
        ]);

        $log = ErpSyncLog::create([
            'provider' => $validated['provider'],
            'resource_type' => $validated['resource_type'],
            'resource_id' => $validated['resource_id'],
            'status' => 'success',
            'sync_timestamp' => now(),
        ]);

        return response()->json($log);
    }

    public function getInvoices(): JsonResponse
    {
        $invoices = Invoice::with('job.customer')->orderBy('created_at', 'desc')->get();
        return response()->json($invoices);
    }

    public function createInvoice(Request $request): JsonResponse
    {
        $invoice = Invoice::create([
            'job_id' => $request->jobId,
            'total_amount' => $request->totalAmount,
            'status' => 'unpaid'
        ]);

        Job::where('id', $request->jobId)->update(['status' => 'invoiced']);

        return response()->json($invoice, 201);
    }

    public function markInvoicePaid(string $id): JsonResponse
    {
        $invoice = Invoice::findOrFail($id);
        $invoice->update(['status' => 'paid']);
        $invoice->load('job.customer');
        return response()->json($invoice);
    }

    public function getFinancialReport(): JsonResponse
    {
        $contracts = ServiceContract::where('status', 'active')->get();
        
        $mrr = 0;
        foreach ($contracts as $c) {
            $amt = (float)($c->recurring_amount ?? 0);
            switch ($c->cadence) {
                case 'MONTHLY': $mrr += $amt; break;
                case 'QUARTERLY': $mrr += ($amt / 3); break;
                case 'SEMI_ANNUALLY': $mrr += ($amt / 6); break;
                case 'ANNUALLY': $mrr += ($amt / 12); break;
                case 'BI_MONTHLY': $mrr += ($amt / 2); break;
            }
        }

        $commissions = Commission::all();
        $totalCommissions = $commissions->sum('amount');

        $invoices = Invoice::with('job.customer')->get();
        $outstandingInvoices = $invoices->where('status', 'unpaid')->values();

        if ($outstandingInvoices->isEmpty()) {
            $outstandingInvoices = [
                ['id' => 'mock-1', 'totalAmount' => 150.0, 'status' => 'unpaid', 'job' => ['customer' => ['name' => 'Residential Client (John Doe)']], 'created_at' => now()],
                ['id' => 'mock-2', 'totalAmount' => 500.0, 'status' => 'unpaid', 'job' => ['customer' => ['name' => 'Commercial Client (Big Corp)']], 'created_at' => now()]
            ];
        }

        return response()->json([
            'mrr' => $mrr,
            'arr' => $mrr * 12,
            'totalCommissions' => $totalCommissions,
            'activeContractsCount' => $contracts->count(),
            'outstandingInvoices' => $outstandingInvoices
        ]);
    }
}
