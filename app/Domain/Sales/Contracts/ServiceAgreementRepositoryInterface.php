<?php

namespace App\Domain\Sales\Contracts;

use App\Domain\Sales\Entities\ServiceAgreement;

interface ServiceAgreementRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?ServiceAgreement;

    /**
     * @return ServiceAgreement[]
     */
    public function findAll(?string $tenantId = null, ?string $customerId = null): array;

    public function save(ServiceAgreement $agreement): void;
}
