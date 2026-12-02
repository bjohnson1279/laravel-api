<?php

namespace App\Application\Sales;

use App\Domain\Billing\ValueObjects\Money;
use App\Domain\Sales\Contracts\ServiceAgreementRepositoryInterface;
use App\Domain\Sales\Entities\ServiceAgreement;
use DateTimeImmutable;
use Illuminate\Support\Str;

class GenerateAgreementUseCase
{
    private ServiceAgreementRepositoryInterface $agreementRepo;

    public function __construct(ServiceAgreementRepositoryInterface $agreementRepo)
    {
        $this->agreementRepo = $agreementRepo;
    }

    public function execute(
        string $tenantId,
        string $customerId,
        string $propertyId,
        string $cadence,
        float $recurringAmount,
        string $startDate
    ): ServiceAgreement {
        $agreement = new ServiceAgreement(
            id: (string)Str::uuid(),
            tenantId: $tenantId,
            customerId: $customerId,
            propertyId: $propertyId,
            cadence: $cadence,
            recurringAmount: Money::fromDollars($recurringAmount),
            startDate: new DateTimeImmutable($startDate),
            status: 'draft'
        );

        $this->agreementRepo->save($agreement);
        return $agreement;
    }
}
