<?php

namespace App\Application\CRM;

use App\Domain\CRM\Contracts\CustomerRepositoryInterface;

class GetCustomerListUseCase
{
    private CustomerRepositoryInterface $customerRepo;

    public function __construct(CustomerRepositoryInterface $customerRepo)
    {
        $this->customerRepo = $customerRepo;
    }

    public function execute(?string $tenantId = null): array
    {
        $customers = $this->customerRepo->findAll($tenantId);

        return array_map(function ($c) {
            return [
                'id' => $c->id,
                'name' => $c->getName(),
                'email' => $c->getEmail()?->value,
                'propertyCount' => count($c->getProperties()),
                'properties' => array_map(function ($p) {
                    return [
                        'id' => $p->id,
                        'address' => $p->address->street,
                        'city' => $p->address->city,
                        'state' => $p->address->state,
                        'zipCode' => $p->address->zipCode,
                    ];
                }, $c->getProperties()),
                'createdAt' => $c->createdAt->format('Y-m-d H:i:s'),
            ];
        }, $customers);
    }
}
