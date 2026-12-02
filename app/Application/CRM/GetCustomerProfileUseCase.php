<?php

namespace App\Application\CRM;

use App\Domain\CRM\Contracts\CustomerRepositoryInterface;

class GetCustomerProfileUseCase
{
    private CustomerRepositoryInterface $customerRepo;

    public function __construct(CustomerRepositoryInterface $customerRepo)
    {
        $this->customerRepo = $customerRepo;
    }

    public function execute(string $customerId, ?string $tenantId = null): ?array
    {
        $customer = $this->customerRepo->findById($customerId, $tenantId);
        if (!$customer) {
            return null;
        }

        $prefs = $customer->getPreferences();
        $healthScore = $customer->getHealthScore();

        return [
            'id' => $customer->id,
            'tenantId' => $customer->tenantId,
            'name' => $customer->getName(),
            'email' => $customer->getEmail()?->value,
            'phone' => $customer->getPhone()?->value,
            'properties' => array_map(function ($p) {
                return [
                    'id' => $p->id,
                    'address' => $p->address->street,
                    'city' => $p->address->city,
                    'state' => $p->address->state,
                    'zipCode' => $p->address->zipCode,
                    'fullAddress' => $p->address->getFullAddress(),
                ];
            }, $customer->getProperties()),
            'preferences' => [
                'smsEnabled' => $prefs->smsEnabled,
                'emailEnabled' => $prefs->emailEnabled,
                'voiceEnabled' => $prefs->voiceEnabled,
                'pushEnabled' => $prefs->pushEnabled,
                'quietHoursStart' => $prefs->quietHoursStart,
                'quietHoursEnd' => $prefs->quietHoursEnd,
                'optOutTimestamp' => $prefs->optOutTimestamp?->format('Y-m-d H:i:s'),
            ],
            'healthScore' => $healthScore ? [
                'score' => $healthScore->score,
                'riskLevel' => $healthScore->riskLevel,
                'factors' => $healthScore->factors,
                'calculatedAt' => $healthScore->calculatedAt->format('Y-m-d H:i:s'),
            ] : null,
            'createdAt' => $customer->createdAt->format('Y-m-d H:i:s'),
        ];
    }
}
