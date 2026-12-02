<?php

namespace App\Domain\Billing\ValueObjects;

use InvalidArgumentException;

final class Money
{
    public readonly int $amountInCents;
    public readonly string $currency;

    private function __construct(
        int $amountInCents,
        string $currency = 'USD'
    ) {
        if (strlen($currency) !== 3) {
            throw new InvalidArgumentException("Invalid ISO-4217 currency code: {$currency}");
        }
        $this->amountInCents = $amountInCents;
        $this->currency = $currency;
    }

    public static function fromCents(int $cents, string $currency = 'USD'): self
    {
        return new self($cents, strtoupper($currency));
    }

    public static function fromDollars(float $dollars, string $currency = 'USD'): self
    {
        return new self((int) round($dollars * 100), strtoupper($currency));
    }

    public static function zero(string $currency = 'USD'): self
    {
        return new self(0, strtoupper($currency));
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);
        return new self($this->amountInCents + $other->amountInCents, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);
        return new self($this->amountInCents - $other->amountInCents, $this->currency);
    }

    public function multiply(float $factor): self
    {
        return new self((int) round($this->amountInCents * $factor), $this->currency);
    }

    public function isGreaterThan(self $other): bool
    {
        $this->assertSameCurrency($other);
        return $this->amountInCents > $other->amountInCents;
    }

    public function isLessThanOrEqual(self $other): bool
    {
        $this->assertSameCurrency($other);
        return $this->amountInCents <= $other->amountInCents;
    }

    public function equals(self $other): bool
    {
        return $this->amountInCents === $other->amountInCents && $this->currency === $other->currency;
    }

    public function toDollars(): float
    {
        return $this->amountInCents / 100.0;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException("Currency mismatch: cannot operate on {$this->currency} and {$other->currency}");
        }
    }
}
