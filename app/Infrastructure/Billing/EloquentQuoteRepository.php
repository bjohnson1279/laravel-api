<?php

namespace App\Infrastructure\Billing;

use App\Domain\Billing\Contracts\QuoteRepositoryInterface;
use App\Domain\Billing\Entities\Quote;
use App\Domain\Billing\ValueObjects\Money;
use App\Models\Quote as EloquentQuote;
use DateTimeImmutable;

class EloquentQuoteRepository implements QuoteRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?Quote
    {
        $row = EloquentQuote::find($id);
        if (!$row) {
            return null;
        }

        return new Quote(
            id: (string) $row->id,
            tenantId: $tenantId ?? '',
            customerId: (string) $row->customer_id,
            propertyId: (string) $row->property_id,
            totalAmount: Money::fromDollars((float) $row->total_amount),
            status: (string) $row->status,
            createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
        );
    }

    public function findAll(?string $tenantId = null, ?string $customerId = null): array
    {
        $query = EloquentQuote::query();
        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        return $query->get()->map(function ($row) use ($tenantId) {
            return new Quote(
                id: (string) $row->id,
                tenantId: $tenantId ?? '',
                customerId: (string) $row->customer_id,
                propertyId: (string) $row->property_id,
                totalAmount: Money::fromDollars((float) $row->total_amount),
                status: (string) $row->status,
                createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
            );
        })->all();
    }

    public function save(Quote $quote): void
    {
        EloquentQuote::updateOrCreate(
            ['id' => $quote->id],
            [
                'customer_id' => $quote->customerId,
                'property_id' => $quote->propertyId,
                'total_amount' => $quote->totalAmount->toDollars(),
                'status' => $quote->getStatus()->value,
            ]
        );
    }
}
