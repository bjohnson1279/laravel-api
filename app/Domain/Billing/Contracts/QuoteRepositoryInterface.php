<?php

namespace App\Domain\Billing\Contracts;

use App\Domain\Billing\Entities\Quote;

interface QuoteRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?Quote;

    /**
     * @return Quote[]
     */
    public function findAll(?string $tenantId = null, ?string $customerId = null): array;

    public function save(Quote $quote): void;
}
