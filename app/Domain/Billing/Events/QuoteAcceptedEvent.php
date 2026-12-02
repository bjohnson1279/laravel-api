<?php

namespace App\Domain\Billing\Events;

use App\Domain\Billing\ValueObjects\Money;
use DateTimeImmutable;

final class QuoteAcceptedEvent
{
    public readonly string $quoteId;
    public readonly string $tenantId;
    public readonly string $customerId;
    public readonly string $propertyId;
    public readonly Money $totalAmount;
    public readonly DateTimeImmutable $occurredOn;

    public function __construct(
        string $quoteId,
        string $tenantId,
        string $customerId,
        string $propertyId,
        Money $totalAmount,
        ?DateTimeImmutable $occurredOn = null
    ) {
        $this->quoteId = $quoteId;
        $this->tenantId = $tenantId;
        $this->customerId = $customerId;
        $this->propertyId = $propertyId;
        $this->totalAmount = $totalAmount;
        $this->occurredOn = $occurredOn ?? new DateTimeImmutable();
    }
}
