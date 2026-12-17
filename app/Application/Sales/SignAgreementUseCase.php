<?php

namespace App\Application\Sales;

use App\Domain\Sales\Contracts\ServiceAgreementRepositoryInterface;
use App\Models\Job;
use App\Models\ServiceContract;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SignAgreementUseCase
{
    private ServiceAgreementRepositoryInterface $agreementRepo;

    public function __construct(ServiceAgreementRepositoryInterface $agreementRepo)
    {
        $this->agreementRepo = $agreementRepo;
    }

    public function execute(string $agreementId, string $signatureSvg, ?string $signerName = null): array
    {
        $agreement = $this->agreementRepo->findById($agreementId);
        if (!$agreement) {
            throw new InvalidArgumentException("Agreement with ID '{$agreementId}' not found.");
        }

        // Domain invariant enforced inside entity
        $event = $agreement->sign($signatureSvg, $signerName);

        // Side effects: contract, first job and the signed agreement commit together.
        return DB::transaction(function () use ($agreement) {
            $contract = ServiceContract::create([
                'tenant_id' => $agreement->tenantId,
                'customer_id' => $agreement->customerId,
                'property_id' => $agreement->propertyId,
                'cadence' => $agreement->cadence,
                'start_date' => $agreement->startDate->format('Y-m-d'),
                'recurring_amount' => $agreement->recurringAmount->toDollars(),
                'status' => 'active',
            ]);

            Job::create([
                'tenant_id' => $agreement->tenantId,
                'customer_id' => $agreement->customerId,
                'property_id' => $agreement->propertyId,
                'contract_id' => $contract->id,
                'status' => 'draft',
                'scheduled_start' => $agreement->startDate->format('Y-m-d H:i:s'),
            ]);

            $agreement->linkContract((string)$contract->id);
            $this->agreementRepo->save($agreement);

            return [
                'agreementId' => $agreement->id,
                'contractId' => (string)$contract->id,
                'status' => $agreement->getStatus(),
                'signedAt' => $agreement->getSignature()?->signedAt->format('Y-m-d H:i:s'),
            ];
        });
    }
}
