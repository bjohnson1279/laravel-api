<?php

namespace App\Domain\CRM\ValueObjects;

use DateTimeImmutable;

final class CommunicationPreferences
{
    public readonly bool $smsEnabled;
    public readonly bool $emailEnabled;
    public readonly bool $voiceEnabled;
    public readonly bool $pushEnabled;
    public readonly ?string $quietHoursStart;
    public readonly ?string $quietHoursEnd;
    public readonly ?DateTimeImmutable $optOutTimestamp;

    public function __construct(
        bool $smsEnabled = true,
        bool $emailEnabled = true,
        bool $voiceEnabled = false,
        bool $pushEnabled = false,
        ?string $quietHoursStart = null,
        ?string $quietHoursEnd = null,
        ?DateTimeImmutable $optOutTimestamp = null
    ) {
        $this->smsEnabled = $smsEnabled;
        $this->emailEnabled = $emailEnabled;
        $this->voiceEnabled = $voiceEnabled;
        $this->pushEnabled = $pushEnabled;
        $this->quietHoursStart = $quietHoursStart;
        $this->quietHoursEnd = $quietHoursEnd;

        // Invariant: If both SMS and Email are disabled, customer is fully opted out -> set timestamp.
        // If either is enabled, clear optOutTimestamp.
        if (!$smsEnabled && !$emailEnabled) {
            $this->optOutTimestamp = $optOutTimestamp ?? new DateTimeImmutable('now');
        } else {
            $this->optOutTimestamp = null;
        }
    }

    public function isFullyOptedOut(): bool
    {
        return !$this->smsEnabled && !$this->emailEnabled;
    }

    public function withUpdatedChannels(
        ?bool $sms = null,
        ?bool $email = null,
        ?bool $voice = null,
        ?bool $push = null
    ): self {
        return new self(
            $sms ?? $this->smsEnabled,
            $email ?? $this->emailEnabled,
            $voice ?? $this->voiceEnabled,
            $push ?? $this->pushEnabled,
            $this->quietHoursStart,
            $this->quietHoursEnd,
            $this->optOutTimestamp
        );
    }
}
