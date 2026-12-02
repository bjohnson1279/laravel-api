<?php

namespace App\Domain\CRM\ValueObjects;

use InvalidArgumentException;

final class EmailAddress
{
    public readonly string $value;

    public function __construct(string $email)
    {
        $trimmed = trim($email);
        if ($trimmed === '') {
            throw new InvalidArgumentException("Email address cannot be empty.");
        }

        $normalized = strtolower($trimmed);
        if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("Invalid email address format: '{$email}'");
        }

        $this->value = $normalized;
    }

    public function equals(EmailAddress $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
