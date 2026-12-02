<?php

namespace App\Domain\Sales\Entities;

use App\Domain\Billing\ValueObjects\Money;
use App\Domain\Sales\ValueObjects\AgreementSignature;
use App\Domain\Sales\Events\AgreementSignedEvent;
use App\Domain\Sales\Events\AgreementCancelledEvent;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

final class ServiceAgreement
{
    public readonly string $id;
    public readonly string $tenantId;
    public readonly string $customerId;
    public readonly string $propertyId;
    public readonly string $cadence;
    public readonly Money $recurringAmount;
    public readonly DateTimeImmutable $startDate;
    public readonly DateTimeImmutable $createdAt;

    private string $status;
    private ?AgreementSignature $signature;
    private ?string $pdfUrl;
    private ?string $contractId;
    private array $domainEvents = [];

    public function __construct(
        string $id,
        string $tenantId,
        string $customerId,
        string $propertyId,
        string $cadence,
        Money $recurringAmount,
        DateTimeImmutable $startDate,
        string $status = 'draft',
        ?AgreementSignature $signature = null,
        ?string $pdfUrl = null,
        ?string $contractId = null,
        ?DateTimeImmutable $createdAt = null
    ) {
        if ($id === '') throw new InvalidArgumentException("Agreement ID cannot be empty.");
        if ($tenantId === '') throw new InvalidArgumentException("Tenant ID cannot be empty.");
        if ($customerId === '') throw new InvalidArgumentException("Customer ID cannot be empty.");
        if ($propertyId === '') throw new InvalidArgumentException("Property ID cannot be empty.");
        if ($cadence === '') throw new InvalidArgumentException("Cadence cannot be empty.");

        $this->id = $id;
        $this->tenantId = $tenantId;
        $this->customerId = $customerId;
        $this->propertyId = $propertyId;
        $this->cadence = $cadence;
        $this->recurringAmount = $recurringAmount;
        $this->startDate = $startDate;
        $this->status = $status;
        $this->signature = $signature;
        $this->pdfUrl = $pdfUrl;
        $this->contractId = $contractId;
        $this->createdAt = $createdAt ?? new DateTimeImmutable('now');
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getSignature(): ?AgreementSignature
    {
        return $this->signature;
    }

    public function getPdfUrl(): ?string
    {
        return $this->pdfUrl;
    }

    public function getContractId(): ?string
    {
        return $this->contractId;
    }

    public function getDomainEvents(): array
    {
        return $this->domainEvents;
    }

    public function clearDomainEvents(): void
    {
        $this->domainEvents = [];
    }

    public function setPdfUrl(string $url): void
    {
        $trimmed = trim($url);
        if ($trimmed === '') throw new InvalidArgumentException("PDF URL cannot be empty.");
        $this->pdfUrl = $trimmed;
    }

    public function send(): void
    {
        if ($this->status !== 'draft') {
            throw new RuntimeException("Cannot mark agreement as sent when status is '{$this->status}'.");
        }
        $this->status = 'sent';
    }

    public function sign(string $signatureSvg, ?string $signerName = null): AgreementSignedEvent
    {
        if ($this->status === 'signed') {
            throw new RuntimeException("Agreement '{$this->id}' is already signed.");
        }
        if ($this->status === 'cancelled') {
            throw new RuntimeException("Cannot sign cancelled agreement '{$this->id}'.");
        }

        $this->signature = new AgreementSignature($signatureSvg, $signerName);
        $this->status = 'signed';

        $event = new AgreementSignedEvent(
            $this->id,
            $this->tenantId,
            $this->customerId,
            $this->propertyId,
            $this->recurringAmount,
            $this->cadence,
            $this->startDate,
            $this->signature->signedAt
        );
        $this->domainEvents[] = $event;
        return $event;
    }

    public function linkContract(string $contractId): void
    {
        if ($contractId === '') throw new InvalidArgumentException("Contract ID cannot be empty.");
        $this->contractId = $contractId;
    }

    public function cancel(?string $reason = null): AgreementCancelledEvent
    {
        if ($this->status === 'cancelled') {
            throw new RuntimeException("Agreement '{$this->id}' is already cancelled.");
        }

        $this->status = 'cancelled';
        $event = new AgreementCancelledEvent($this->id, $this->tenantId, $reason);
        $this->domainEvents[] = $event;
        return $event;
    }
}
