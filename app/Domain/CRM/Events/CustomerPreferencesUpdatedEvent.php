<?php

namespace App\Domain\CRM\Events;

use App\Domain\CRM\ValueObjects\CommunicationPreferences;
use DateTimeImmutable;

final class CustomerPreferencesUpdatedEvent
{
    public readonly string $customerId;
    public readonly string $tenantId;
    public readonly CommunicationPreferences $preferences;
    public readonly DateTimeImmutable $occurredAt;

    public function __construct(
        string $customerId,
        string $tenantId,
        CommunicationPreferences $preferences,
        ?DateTimeImmutable $occurredAt = null
    ) {
        $this->customerId = $customerId;
        $this->tenantId = $tenantId;
        $this->preferences = $preferences;
        $this->occurredAt = $occurredAt ?? new DateTimeImmutable('now');
    }
}
