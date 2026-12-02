<?php

namespace App\Domain\CRM\Contracts;

use App\Domain\CRM\Entities\Customer;

interface CustomerRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?Customer;

    /**
     * @return Customer[]
     */
    public function findAll(?string $tenantId = null): array;

    public function save(Customer $customer): void;
}
