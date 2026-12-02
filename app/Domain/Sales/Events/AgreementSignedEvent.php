<?php

namespace App\Domain\Sales\Events;

use App\Domain\Billing\ValueObjects\Money;
use DateTimeImmutable;

final class AgreementSignedEvent
{
    public readonly string $agreementId;
    public readonly string $tenantId;
    public readonly string $customerId;
    public readonly string $propertyId;
    public readonly Money $recurringAmount;
    public readonly string $cadence;
    public readonly DateTimeImmutable $startDate;
    public readonly DateTimeImmutable $signedAt;
    public readonly DateTimeImmutable $occurredAt;

    public function __construct(
        string $agreementId,
        string $tenantId,
        string $customerId,
        string $propertyId,
        Money $recurringAmount,
        string $cadence,
        DateTimeImmutable $startDate,
        DateTimeImmutable $signedAt,
        ?DateTimeImmutable $occurredAt = null
    ) {
        $this->agreementId = $agreementId;
        $this->tenantId = $tenantId;
        $this->customerId = $customerId;
        $this->propertyId = $propertyId;
        $this->recurringAmount = $recurringAmount;
        $this->cadence = $cadence;
        $this->startDate = $startDate;
        $this->signedAt = $signedAt;
        $this->occurredAt = $occurredAt ?? new DateTimeImmutable('now');
    }
}
