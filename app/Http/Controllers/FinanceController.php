<?php

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Models\Payment;
use App\Models\ErpSyncLog;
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
}
