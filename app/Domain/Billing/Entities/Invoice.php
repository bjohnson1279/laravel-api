<?php

namespace App\Domain\Billing\Entities;

use App\Domain\Billing\Enums\InvoiceStatus;
use App\Domain\Billing\Events\InvoicePaidEvent;
use App\Domain\Billing\ValueObjects\Money;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

class Invoice
{
    private InvoiceStatus $status;
    private Money $paidAmount;
    /** @var InvoicePaidEvent[] */
    private array $domainEvents = [];

    public function __construct(
        public readonly string $id,
        public readonly string $tenantId,
        public readonly string $customerId,
        public readonly string $jobId,
        public readonly Money $totalAmount,
        ?Money $paidAmount = null,
        InvoiceStatus|string $status = InvoiceStatus::Unpaid,
        public readonly ?DateTimeImmutable $createdAt = null
    ) {
        if ($totalAmount->amountInCents <= 0) {
            throw new InvalidArgumentException("Invoice total amount must be positive. Received: {$totalAmount->amountInCents} cents");
        }
        $this->paidAmount = $paidAmount ?? Money::zero($totalAmount->currency);
        $this->status = is_string($status) ? InvoiceStatus::from(strtolower($status)) : $status;
    }

    public function getStatus(): InvoiceStatus
    {
        return $this->status;
    }

    public function getPaidAmount(): Money
    {
        return $this->paidAmount;
    }

    public function getRemainingBalance(): Money
    {
        return $this->totalAmount->subtract($this->paidAmount);
    }

    /**
     * @return InvoicePaidEvent[]
     */
    public function getDomainEvents(): array
    {
        return $this->domainEvents;
    }

    public function clearDomainEvents(): void
    {
        $this->domainEvents = [];
    }

    public function applyPayment(Money $paymentAmount): ?InvoicePaidEvent
    {
        if ($this->status === InvoiceStatus::Paid) {
            throw new RuntimeException("Invoice {$this->id} is already fully paid.");
        }
        if ($this->status === InvoiceStatus::Void) {
            throw new RuntimeException("Cannot apply payment to voided invoice {$this->id}.");
        }
        if ($paymentAmount->amountInCents <= 0) {
            throw new InvalidArgumentException("Payment amount must be greater than zero.");
        }
        if ($paymentAmount->isGreaterThan($this->getRemainingBalance())) {
            throw new RuntimeException(
                sprintf("Payment amount of $%.2f exceeds remaining balance of $%.2f.", $paymentAmount->toDollars(), $this->getRemainingBalance()->toDollars())
            );
        }

        $this->paidAmount = $this->paidAmount->add($paymentAmount);

        if ($this->paidAmount->equals($this->totalAmount)) {
            $this->status = InvoiceStatus::Paid;
            $event = new InvoicePaidEvent(
                $this->id,
                $this->tenantId,
                $this->customerId,
                $this->jobId,
                $this->totalAmount
            );
            $this->domainEvents[] = $event;
            return $event;
        }

        $this->status = InvoiceStatus::PartiallyPaid;
        return null;
    }

    public function void(): void
    {
        if ($this->paidAmount->amountInCents > 0) {
            throw new RuntimeException("Cannot void an invoice that has payments applied. Please refund payments first.");
        }
        $this->status = InvoiceStatus::Void;
    }
}
