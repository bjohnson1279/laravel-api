<?php

namespace App\Infrastructure\Sales;

use App\Domain\Billing\ValueObjects\Money;
use App\Domain\Sales\Contracts\ServiceAgreementRepositoryInterface;
use App\Domain\Sales\Entities\ServiceAgreement as DomainAgreement;
use App\Domain\Sales\ValueObjects\AgreementSignature;
use App\Models\ServiceAgreement as EloquentAgreement;
use DateTimeImmutable;

class EloquentServiceAgreementRepository implements ServiceAgreementRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?DomainAgreement
    {
        $query = EloquentAgreement::where('id', $id);
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        $row = $query->first();
        if (!$row) {
            return null;
        }

        return $this->mapToDomain($row);
    }

    public function findAll(?string $tenantId = null, ?string $customerId = null): array
    {
        $query = EloquentAgreement::query();
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }
        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        return $query->orderBy('created_at', 'desc')->get()->map(
            fn($row) => $this->mapToDomain($row)
        )->all();
    }

    public function save(DomainAgreement $agreement): void
    {
        $sig = $agreement->getSignature();
        // id and contract_id aren't mass-assignable: updateOrCreate dropped both,
        // so a new agreement got a different id than the one returned to callers.
        $row = EloquentAgreement::find($agreement->id) ?? new EloquentAgreement();
        $row->forceFill([
                'id' => $agreement->id,
                'tenant_id' => $agreement->tenantId,
                'customer_id' => $agreement->customerId,
                'property_id' => $agreement->propertyId,
                'cadence' => $agreement->cadence,
                'recurring_amount' => $agreement->recurringAmount->toDollars(),
                'start_date' => $agreement->startDate->format('Y-m-d'),
                'status' => $agreement->getStatus(),
                'signature_svg' => $sig?->signatureSvg,
                'signed_at' => $sig?->signedAt ? $sig->signedAt->format('Y-m-d H:i:s') : null,
                'pdf_url' => $agreement->getPdfUrl(),
                'contract_id' => $agreement->getContractId(),
        ])->save();
    }

    private function mapToDomain(EloquentAgreement $row): DomainAgreement
    {
        $sig = null;
        if (!empty($row->signature_svg)) {
            $sig = new AgreementSignature(
                (string)$row->signature_svg,
                null,
                $row->signed_at ? new DateTimeImmutable($row->signed_at) : null
            );
        }

        return new DomainAgreement(
            id: (string)$row->id,
            tenantId: (string)$row->tenant_id,
            customerId: (string)$row->customer_id,
            propertyId: (string)$row->property_id,
            cadence: (string)$row->cadence,
            recurringAmount: Money::fromDollars((float)$row->recurring_amount),
            startDate: new DateTimeImmutable($row->start_date),
            status: (string)($row->status ?? 'draft'),
            signature: $sig,
            pdfUrl: $row->pdf_url ? (string)$row->pdf_url : null,
            contractId: $row->contract_id ? (string)$row->contract_id : null,
            createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
        );
    }
}
