<?php

namespace App\Domain\Sales\Entities;

use App\Domain\Billing\ValueObjects\Money;
use App\Domain\Sales\ValueObjects\TerritoryPolygon;
use DateTimeImmutable;
use InvalidArgumentException;

final class Territory
{
    public readonly string $id;
    public readonly string $tenantId;
    public readonly DateTimeImmutable $createdAt;

    private string $name;
    private ?string $description;
    private ?string $assignedRepId;
    private string $color;
    private TerritoryPolygon $polygon;
    private Money $quotaTarget;
    private bool $isActive;

    public function __construct(
        string $id,
        string $tenantId,
        string $name,
        TerritoryPolygon $polygon,
        ?string $description = null,
        ?string $assignedRepId = null,
        ?string $color = null,
        ?Money $quotaTarget = null,
        bool $isActive = true,
        ?DateTimeImmutable $createdAt = null
    ) {
        if ($id === '') throw new InvalidArgumentException("Territory ID cannot be empty.");
        if ($tenantId === '') throw new InvalidArgumentException("Tenant ID cannot be empty.");
        $trimmedName = trim($name);
        if ($trimmedName === '') throw new InvalidArgumentException("Territory name cannot be empty.");

        $this->id = $id;
        $this->tenantId = $tenantId;
        $this->name = $trimmedName;
        $this->polygon = $polygon;
        $this->description = $description ? trim($description) : null;
        $this->assignedRepId = $assignedRepId;
        $this->color = $color ? trim($color) : '#3b82f6';
        $this->quotaTarget = $quotaTarget ?? Money::zero();
        $this->isActive = $isActive;
        $this->createdAt = $createdAt ?? new DateTimeImmutable('now');
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getAssignedRepId(): ?string
    {
        return $this->assignedRepId;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function getPolygon(): TerritoryPolygon
    {
        return $this->polygon;
    }

    public function getQuotaTarget(): Money
    {
        return $this->quotaTarget;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function updateName(string $name): void
    {
        $trimmed = trim($name);
        if ($trimmed === '') throw new InvalidArgumentException("Territory name cannot be empty.");
        $this->name = $trimmed;
    }

    public function updateDescription(?string $desc): void
    {
        $this->description = $desc ? trim($desc) : null;
    }

    public function updatePolygon(TerritoryPolygon $polygon): void
    {
        $this->polygon = $polygon;
    }

    public function assignRep(?string $repId): void
    {
        $this->assignedRepId = $repId;
    }

    public function updateColor(string $color): void
    {
        $trimmed = trim($color);
        if ($trimmed === '') throw new InvalidArgumentException("Territory color cannot be empty.");
        $this->color = $trimmed;
    }

    public function updateQuotaTarget(Money $quota): void
    {
        $this->quotaTarget = $quota;
    }

    public function activate(): void
    {
        $this->isActive = true;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }
}
