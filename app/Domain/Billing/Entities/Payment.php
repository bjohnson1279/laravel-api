<?php

namespace App\Domain\Billing\Entities;

use App\Domain\Billing\Enums\PaymentMethod;
use App\Domain\Billing\ValueObjects\Money;
use DateTimeImmutable;
use InvalidArgumentException;

class Payment
{
    public function __construct(
        public readonly string $id,
        public readonly string $tenantId,
        public readonly string $customerId,
        public readonly Money $amount,
        public readonly PaymentMethod|string $method,
        public readonly string $status = 'completed',
        public readonly ?string $invoiceId = null,
        public readonly ?string $externalTransactionId = null,
        public readonly ?DateTimeImmutable $createdAt = null
    ) {
        if ($amount->amountInCents <= 0) {
            throw new InvalidArgumentException("Payment amount must be greater than zero.");
        }
    }
}
