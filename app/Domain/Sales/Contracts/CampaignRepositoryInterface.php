<?php

namespace App\Domain\Sales\Contracts;

use App\Domain\Sales\Entities\SalesCampaign;

interface CampaignRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?SalesCampaign;

    /**
     * @return SalesCampaign[]
     */
    public function findAll(?string $tenantId = null): array;

    public function save(SalesCampaign $campaign): void;
}
