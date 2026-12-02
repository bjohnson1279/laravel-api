<?php

namespace App\Domain\Sales\Events;

use DateTimeImmutable;

final class AgreementCancelledEvent
{
    public readonly string $agreementId;
    public readonly string $tenantId;
    public readonly ?string $reason;
    public readonly DateTimeImmutable $occurredAt;

    public function __construct(
        string $agreementId,
        string $tenantId,
        ?string $reason = null,
        ?DateTimeImmutable $occurredAt = null
    ) {
        $this->agreementId = $agreementId;
        $this->tenantId = $tenantId;
        $this->reason = $reason;
        $this->occurredAt = $occurredAt ?? new DateTimeImmutable('now');
    }
}
