<?php

namespace App\Domains\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Application\Billing\AcceptQuoteUseCase;
use App\Application\Billing\RecordPaymentUseCase;
use App\Application\Billing\GetFinancialReportUseCase;
use App\Infrastructure\Billing\EloquentQuoteRepository;
use App\Infrastructure\Billing\EloquentInvoiceRepository;
use App\Infrastructure\Billing\EloquentPaymentRepository;
use App\Models\Quote;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\ErpSyncLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class FinanceController extends Controller
{
    private AcceptQuoteUseCase $acceptQuoteUseCase;
    private RecordPaymentUseCase $recordPaymentUseCase;
    private GetFinancialReportUseCase $getFinancialReportUseCase;

    public function __construct()
    {
        $quoteRepo = new EloquentQuoteRepository();
        $invoiceRepo = new EloquentInvoiceRepository();
        $paymentRepo = new EloquentPaymentRepository();

        $this->acceptQuoteUseCase = new AcceptQuoteUseCase($quoteRepo);
        $this->recordPaymentUseCase = new RecordPaymentUseCase($invoiceRepo, $paymentRepo);
        $this->getFinancialReportUseCase = new GetFinancialReportUseCase();
    }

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

    public function acceptQuote(Request $request, string $quoteId): JsonResponse
    {
        try {
            // quotes has no tenant column: the new job takes the caller's tenant.
            $result = $this->acceptQuoteUseCase->execute($quoteId, (string) $request->attributes->get('tenant_id', ''));
            $quote = Quote::findOrFail($quoteId);
            return response()->json($quote);
        } catch (RuntimeException $e) {
            abort(404, $e->getMessage());
        }
    }

    public function recordPayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'invoice_id' => 'nullable|uuid',
            'customer_id' => 'required|uuid',
            'amount' => 'required|numeric',
            'method' => 'required|string',
        ]);

        try {
            $paymentDto = $this->recordPaymentUseCase->execute(
                customerId: $validated['customer_id'],
                amount: (float) $validated['amount'],
                method: $validated['method'],
                invoiceId: $validated['invoice_id'] ?? null
            );
            $payment = \App\Models\Payment::find($paymentDto['id']);
            return response()->json($payment, 201);
        } catch (\Exception $e) {
            abort(400, $e->getMessage());
        }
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
        $report = $this->getFinancialReportUseCase->execute();
        return response()->json($report);
    }
}
