<?php

namespace App\Domain\Billing\Contracts;

use App\Domain\Billing\Entities\Invoice;

interface InvoiceRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?Invoice;

    public function findByJobId(string $jobId, ?string $tenantId = null): ?Invoice;

    /**
     * @return Invoice[]
     */
    public function findOutstanding(?string $tenantId = null): array;

    /**
     * @return Invoice[]
     */
    public function findAll(?string $tenantId = null, ?string $customerId = null): array;

    public function save(Invoice $invoice): void;
}
