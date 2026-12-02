<?php

namespace App\Domain\CRM\Entities;

use App\Domain\CRM\ValueObjects\Address;

final class Property
{
    public readonly string $id;
    public readonly string $customerId;
    public readonly Address $address;

    public function __construct(string $id, string $customerId, Address $address)
    {
        $this->id = $id;
        $this->customerId = $customerId;
        $this->address = $address;
    }
}
