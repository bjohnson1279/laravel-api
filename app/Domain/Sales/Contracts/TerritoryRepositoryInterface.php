<?php

namespace App\Domain\Sales\Contracts;

use App\Domain\Sales\Entities\Territory;

interface TerritoryRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?Territory;

    /**
     * @return Territory[]
     */
    public function findAll(?string $tenantId = null): array;

    public function save(Territory $territory): void;
}
