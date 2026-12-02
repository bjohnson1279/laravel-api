<?php

namespace App\Application\Billing;

use App\Domain\Billing\Contracts\InvoiceRepositoryInterface;
use App\Domain\Billing\Contracts\PaymentRepositoryInterface;
use App\Domain\Billing\Entities\Payment;
use App\Domain\Billing\ValueObjects\Money;
use Illuminate\Support\Str;
use RuntimeException;

class RecordPaymentUseCase
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoiceRepo,
        private readonly PaymentRepositoryInterface $paymentRepo
    ) {}

    public function execute(
        string $customerId,
        float $amount,
        string $method,
        ?string $invoiceId = null,
        string $tenantId = ''
    ): array {
        $paymentMoney = Money::fromDollars($amount);
        $paymentId = (string) Str::uuid();
        $externalTxnId = 'mock_tx_' . Str::random(8);

        $invoiceDto = null;
        if ($invoiceId) {
            $invoice = $this->invoiceRepo->findById($invoiceId, $tenantId);
            if (!$invoice) {
                throw new RuntimeException("Invoice {$invoiceId} not found");
            }

            // Enforce invoice payment invariants
            $invoice->applyPayment($paymentMoney);
            $this->invoiceRepo->save($invoice);

            $invoiceDto = [
                'id' => $invoice->id,
                'status' => $invoice->getStatus()->value,
                'remainingBalance' => $invoice->getRemainingBalance()->toDollars(),
            ];
        }

        $payment = new Payment(
            id: $paymentId,
            tenantId: $tenantId,
            customerId: $customerId,
            amount: $paymentMoney,
            method: $method,
            status: 'completed',
            invoiceId: $invoiceId,
            externalTransactionId: $externalTxnId
        );

        $this->paymentRepo->save($payment);

        return [
            'id' => $payment->id,
            'invoice_id' => $payment->invoiceId,
            'customer_id' => $payment->customerId,
            'amount' => $payment->amount->toDollars(),
            'method' => is_string($payment->method) ? $payment->method : $payment->method->value,
            'status' => $payment->status,
            'external_transaction_id' => $payment->externalTransactionId,
            'invoice' => $invoiceDto,
        ];
    }
}
