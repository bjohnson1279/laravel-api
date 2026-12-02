<?php

namespace App\Domain\CRM\ValueObjects;

use InvalidArgumentException;

final class Address
{
    public readonly string $street;
    public readonly string $city;
    public readonly string $state;
    public readonly string $zipCode;
    public readonly string $country;

    public function __construct(
        string $street,
        string $city = '',
        string $state = '',
        string $zipCode = '',
        string $country = 'US'
    ) {
        $trimmedStreet = trim($street);
        if ($trimmedStreet === '') {
            throw new InvalidArgumentException("Street address cannot be empty.");
        }

        $this->street = $trimmedStreet;
        $this->city = trim($city);
        $this->state = trim($state);
        $this->zipCode = trim($zipCode);
        $this->country = strtoupper(trim($country));
    }

    public function getFullAddress(): string
    {
        $parts = [$this->street];
        if ($this->city !== '') {
            $parts[] = $this->city;
        }
        if ($this->state !== '' && $this->zipCode !== '') {
            $parts[] = "{$this->state} {$this->zipCode}";
        } elseif ($this->state !== '') {
            $parts[] = $this->state;
        } elseif ($this->zipCode !== '') {
            $parts[] = $this->zipCode;
        }

        return implode(', ', $parts);
    }

    public function equals(Address $other): bool
    {
        return strtolower($this->street) === strtolower($other->street)
            && strtolower($this->city) === strtolower($other->city)
            && strtolower($this->state) === strtolower($other->state)
            && $this->zipCode === $other->zipCode
            && $this->country === $other->country;
    }

    public function __toString(): string
    {
        return $this->getFullAddress();
    }
}
