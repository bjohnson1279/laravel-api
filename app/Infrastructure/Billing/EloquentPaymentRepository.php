<?php

namespace App\Infrastructure\Billing;

use App\Domain\Billing\Contracts\PaymentRepositoryInterface;
use App\Domain\Billing\Entities\Payment;
use App\Domain\Billing\ValueObjects\Money;
use App\Models\Payment as EloquentPayment;
use DateTimeImmutable;

class EloquentPaymentRepository implements PaymentRepositoryInterface
{
    public function save(Payment $payment): void
    {
        // id is not mass-assignable, so create() would mint a different one and
        // callers that look the payment up by $payment->id would find nothing.
        (new EloquentPayment())->forceFill([
            'id' => $payment->id,
            'invoice_id' => $payment->invoiceId,
            'customer_id' => $payment->customerId,
            'amount' => $payment->amount->toDollars(),
            'method' => is_string($payment->method) ? $payment->method : $payment->method->value,
            'status' => $payment->status,
            'external_transaction_id' => $payment->externalTransactionId,
        ])->save();
    }

    public function findAll(?string $tenantId = null, ?string $customerId = null): array
    {
        $query = EloquentPayment::query();
        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        return $query->get()->map(function ($row) use ($tenantId) {
            return new Payment(
                id: (string) $row->id,
                tenantId: $tenantId ?? '',
                customerId: (string) $row->customer_id,
                amount: Money::fromDollars((float) $row->amount),
                method: (string) $row->method,
                status: (string) $row->status,
                invoiceId: $row->invoice_id ? (string) $row->invoice_id : null,
                externalTransactionId: $row->external_transaction_id,
                createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
            );
        })->all();
    }
}
