<?php

namespace App\Domain\CRM\Entities;

use App\Domain\CRM\ValueObjects\EmailAddress;
use App\Domain\CRM\ValueObjects\PhoneNumber;
use App\Domain\CRM\ValueObjects\CommunicationPreferences;
use App\Domain\CRM\ValueObjects\HealthScore;
use App\Domain\CRM\Events\CustomerPreferencesUpdatedEvent;
use DateTimeImmutable;
use InvalidArgumentException;

final class Customer
{
    public readonly string $id;
    public readonly string $tenantId;
    public readonly ?string $userId;
    private string $name;
    private ?EmailAddress $email;
    private ?PhoneNumber $phone;
    /** @var Property[] */
    private array $properties;
    private CommunicationPreferences $preferences;
    private ?HealthScore $healthScore;
    public readonly DateTimeImmutable $createdAt;
    private array $domainEvents = [];

    public function __construct(
        string $id,
        string $tenantId,
        string $name,
        ?string $userId = null,
        ?EmailAddress $email = null,
        ?PhoneNumber $phone = null,
        array $properties = [],
        ?CommunicationPreferences $preferences = null,
        ?HealthScore $healthScore = null,
        ?DateTimeImmutable $createdAt = null
    ) {
        $trimmedName = trim($name);
        if ($trimmedName === '') {
            throw new InvalidArgumentException("Customer name cannot be empty.");
        }

        $this->id = $id;
        $this->tenantId = $tenantId;
        $this->userId = $userId;
        $this->name = $trimmedName;
        $this->email = $email;
        $this->phone = $phone;
        $this->properties = array_values($properties);
        $this->preferences = $preferences ?? new CommunicationPreferences();
        $this->healthScore = $healthScore;
        $this->createdAt = $createdAt ?? new DateTimeImmutable('now');
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): ?EmailAddress
    {
        return $this->email;
    }

    public function getPhone(): ?PhoneNumber
    {
        return $this->phone;
    }

    /**
     * @return Property[]
     */
    public function getProperties(): array
    {
        return $this->properties;
    }

    public function getPreferences(): CommunicationPreferences
    {
        return $this->preferences;
    }

    public function getHealthScore(): ?HealthScore
    {
        return $this->healthScore;
    }

    public function getDomainEvents(): array
    {
        return $this->domainEvents;
    }

    public function clearDomainEvents(): void
    {
        $this->domainEvents = [];
    }

    public function updateName(string $name): void
    {
        $trimmed = trim($name);
        if ($trimmed === '') {
            throw new InvalidArgumentException("Customer name cannot be empty.");
        }
        $this->name = $trimmed;
    }

    public function updatePreferences(CommunicationPreferences $preferences): CustomerPreferencesUpdatedEvent
    {
        $this->preferences = $preferences;
        $event = new CustomerPreferencesUpdatedEvent($this->id, $this->tenantId, $preferences);
        $this->domainEvents[] = $event;
        return $event;
    }

    public function addProperty(Property $property): void
    {
        foreach ($this->properties as $existing) {
            if ($existing->id === $property->id) {
                throw new InvalidArgumentException("Property {$property->id} is already linked to Customer {$this->id}.");
            }
        }
        $this->properties[] = $property;
    }

    public function assignHealthScore(HealthScore $score): void
    {
        $this->healthScore = $score;
    }
}
