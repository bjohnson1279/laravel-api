<?php

namespace App\Domain\CRM\ValueObjects;

use InvalidArgumentException;

final class PhoneNumber
{
    public readonly string $value;

    public function __construct(string $phone)
    {
        $trimmed = trim($phone);
        if ($trimmed === '') {
            throw new InvalidArgumentException("Phone number cannot be empty.");
        }

        $cleaned = preg_replace('/(?!^\+)[^\d]/', '', $trimmed);
        $digits = preg_replace('/\D/', '', $cleaned);

        if (strlen($digits) < 10) {
            throw new InvalidArgumentException("Invalid phone number: must contain at least 10 digits. Received: '{$phone}'");
        }

        $this->value = $cleaned;
    }

    public function equals(PhoneNumber $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
