<?php

namespace App\Domain\Billing\Contracts;

use App\Domain\Billing\Entities\Payment;

interface PaymentRepositoryInterface
{
    public function save(Payment $payment): void;

    /**
     * @return Payment[]
     */
    public function findAll(?string $tenantId = null, ?string $customerId = null): array;
}
