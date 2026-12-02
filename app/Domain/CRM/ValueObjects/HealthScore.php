<?php

namespace App\Domain\CRM\ValueObjects;

use DateTimeImmutable;

final class HealthScore
{
    public readonly int $score;
    public readonly string $riskLevel;
    public readonly array $factors;
    public readonly DateTimeImmutable $calculatedAt;

    public function __construct(
        int $score,
        array $factors = [],
        ?DateTimeImmutable $calculatedAt = null
    ) {
        $clampedScore = max(0, min(100, $score));
        $this->score = $clampedScore;
        $this->factors = $factors;
        $this->calculatedAt = $calculatedAt ?? new DateTimeImmutable('now');

        if ($clampedScore < 40) {
            $this->riskLevel = 'high';
        } elseif ($clampedScore <= 70) {
            $this->riskLevel = 'medium';
        } else {
            $this->riskLevel = 'low';
        }
    }

    public function isHighRisk(): bool
    {
        return $this->riskLevel === 'high';
    }

    public function equals(HealthScore $other): bool
    {
        return $this->score === $other->score && $this->riskLevel === $other->riskLevel;
    }
}
