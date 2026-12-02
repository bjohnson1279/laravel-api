<?php

namespace App\Domain\Billing\Events;

use App\Domain\Billing\ValueObjects\Money;
use DateTimeImmutable;

final class InvoicePaidEvent
{
    public readonly string $invoiceId;
    public readonly string $tenantId;
    public readonly string $customerId;
    public readonly string $jobId;
    public readonly Money $totalAmount;
    public readonly DateTimeImmutable $occurredOn;

    public function __construct(
        string $invoiceId,
        string $tenantId,
        string $customerId,
        string $jobId,
        Money $totalAmount,
        ?DateTimeImmutable $occurredOn = null
    ) {
        $this->invoiceId = $invoiceId;
        $this->tenantId = $tenantId;
        $this->customerId = $customerId;
        $this->jobId = $jobId;
        $this->totalAmount = $totalAmount;
        $this->occurredOn = $occurredOn ?? new DateTimeImmutable();
    }
}
