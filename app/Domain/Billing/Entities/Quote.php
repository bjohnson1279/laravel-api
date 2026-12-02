<?php

namespace App\Domain\Billing\Entities;

use App\Domain\Billing\Enums\QuoteStatus;
use App\Domain\Billing\Events\QuoteAcceptedEvent;
use App\Domain\Billing\ValueObjects\Money;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

class Quote
{
    private QuoteStatus $status;
    private ?DateTimeImmutable $acceptedAt;
    /** @var QuoteAcceptedEvent[] */
    private array $domainEvents = [];

    public function __construct(
        public readonly string $id,
        public readonly string $tenantId,
        public readonly string $customerId,
        public readonly string $propertyId,
        public readonly Money $totalAmount,
        QuoteStatus|string $status = QuoteStatus::Draft,
        public readonly ?DateTimeImmutable $createdAt = null,
        ?DateTimeImmutable $acceptedAt = null
    ) {
        if ($totalAmount->amountInCents < 0) {
            throw new InvalidArgumentException("Quote total amount cannot be negative.");
        }
        $this->status = is_string($status) ? QuoteStatus::from(strtolower($status)) : $status;
        $this->acceptedAt = $acceptedAt;
    }

    public function getStatus(): QuoteStatus
    {
        return $this->status;
    }

    public function getAcceptedAt(): ?DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    /**
     * @return QuoteAcceptedEvent[]
     */
    public function getDomainEvents(): array
    {
        return $this->domainEvents;
    }

    public function clearDomainEvents(): void
    {
        $this->domainEvents = [];
    }

    public function accept(): QuoteAcceptedEvent
    {
        if ($this->status === QuoteStatus::Accepted) {
            throw new RuntimeException("Quote {$this->id} is already accepted.");
        }
        if ($this->status === QuoteStatus::Rejected) {
            throw new RuntimeException("Cannot accept rejected quote {$this->id}.");
        }

        $this->status = QuoteStatus::Accepted;
        $this->acceptedAt = new DateTimeImmutable();

        $event = new QuoteAcceptedEvent(
            $this->id,
            $this->tenantId,
            $this->customerId,
            $this->propertyId,
            $this->totalAmount,
            $this->acceptedAt
        );
        $this->domainEvents[] = $event;
        return $event;
    }

    public function reject(): void
    {
        if ($this->status === QuoteStatus::Accepted) {
            throw new RuntimeException("Cannot reject already accepted quote {$this->id}.");
        }
        $this->status = QuoteStatus::Rejected;
    }
}
