<?php

namespace App\Application\Billing;

use App\Domain\Billing\Contracts\QuoteRepositoryInterface;
use App\Models\Job;
use Illuminate\Support\Str;
use RuntimeException;

class AcceptQuoteUseCase
{
    public function __construct(
        private readonly QuoteRepositoryInterface $quoteRepo
    ) {}

    public function execute(string $quoteId, string $tenantId = ''): array
    {
        $quote = $this->quoteRepo->findById($quoteId, $tenantId);
        if (!$quote) {
            throw new RuntimeException("Quote {$quoteId} not found");
        }

        // Enforce domain aggregate invariant
        $quote->accept();
        $this->quoteRepo->save($quote);

        // Cross-aggregate invariant: provision corresponding draft service job
        $job = Job::create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId ?: $quote->tenantId,
            'customer_id' => $quote->customerId,
            'property_id' => $quote->propertyId,
            'status' => 'draft',
        ]);

        return [
            'quote' => [
                'id' => $quote->id,
                'status' => $quote->getStatus()->value,
                'customerId' => $quote->customerId,
                'propertyId' => $quote->propertyId,
                'totalAmount' => $quote->totalAmount->toDollars(),
                'acceptedAt' => $quote->getAcceptedAt()?->format(DATE_ATOM),
            ],
            'job' => $job,
        ];
    }
}
