<?php

namespace App\Domain\Sales\Entities;

use App\Domain\Billing\ValueObjects\Money;
use DateTimeImmutable;
use InvalidArgumentException;

final class SalesCampaign
{
    public readonly string $id;
    public readonly string $tenantId;
    public readonly DateTimeImmutable $createdAt;

    private string $name;
    private ?Money $budget;
    private ?DateTimeImmutable $startDate;
    private ?DateTimeImmutable $endDate;
    private string $status;

    public function __construct(
        string $id,
        string $tenantId,
        string $name,
        ?Money $budget = null,
        ?DateTimeImmutable $startDate = null,
        ?DateTimeImmutable $endDate = null,
        string $status = 'draft',
        ?DateTimeImmutable $createdAt = null
    ) {
        if ($id === '') throw new InvalidArgumentException("Campaign ID cannot be empty.");
        if ($tenantId === '') throw new InvalidArgumentException("Tenant ID cannot be empty.");
        $trimmedName = trim($name);
        if ($trimmedName === '') throw new InvalidArgumentException("Campaign name cannot be empty.");

        if ($startDate && $endDate && $endDate < $startDate) {
            throw new InvalidArgumentException("Campaign end date cannot precede start date.");
        }

        $this->id = $id;
        $this->tenantId = $tenantId;
        $this->name = $trimmedName;
        $this->budget = $budget;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->status = $status;
        $this->createdAt = $createdAt ?? new DateTimeImmutable('now');
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getBudget(): ?Money
    {
        return $this->budget;
    }

    public function getStartDate(): ?DateTimeImmutable
    {
        return $this->startDate;
    }

    public function getEndDate(): ?DateTimeImmutable
    {
        return $this->endDate;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function activate(): void
    {
        $this->status = 'active';
    }

    public function pause(): void
    {
        $this->status = 'paused';
    }

    public function complete(): void
    {
        $this->status = 'completed';
    }

    public function updateBudget(?Money $budget): void
    {
        $this->budget = $budget;
    }
}
