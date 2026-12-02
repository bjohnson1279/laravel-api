<?php

namespace App\Application\CRM;

use App\Domain\CRM\Contracts\CustomerRepositoryInterface;
use App\Domain\CRM\Services\CustomerHealthScoreCalculator;
use InvalidArgumentException;

class CalculateCustomerHealthScoreUseCase
{
    private CustomerRepositoryInterface $customerRepo;

    public function __construct(CustomerRepositoryInterface $customerRepo)
    {
        $this->customerRepo = $customerRepo;
    }

    public function execute(
        string $customerId,
        ?string $tenantId,
        int $unpaidInvoicesCount,
        bool $hasActiveContract,
        bool $hasRecentContact,
        ?float $monthsSinceLastJob
    ): array {
        $customer = $this->customerRepo->findById($customerId, $tenantId);
        if (!$customer) {
            throw new InvalidArgumentException("Customer with ID '{$customerId}' not found.");
        }

        $healthScore = CustomerHealthScoreCalculator::calculate(
            $unpaidInvoicesCount,
            $hasActiveContract,
            $hasRecentContact,
            $monthsSinceLastJob
        );

        $customer->assignHealthScore($healthScore);
        $this->customerRepo->save($customer);

        return [
            'customerId' => $customer->id,
            'score' => $healthScore->score,
            'riskLevel' => $healthScore->riskLevel,
            'factors' => $healthScore->factors,
            'calculatedAt' => $healthScore->calculatedAt->format('Y-m-d H:i:s'),
        ];
    }
}
