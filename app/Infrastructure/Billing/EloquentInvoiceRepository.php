<?php

namespace App\Infrastructure\Billing;

use App\Domain\Billing\Contracts\InvoiceRepositoryInterface;
use App\Domain\Billing\Entities\Invoice;
use App\Domain\Billing\ValueObjects\Money;
use App\Models\Invoice as EloquentInvoice;
use DateTimeImmutable;

class EloquentInvoiceRepository implements InvoiceRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?Invoice
    {
        $row = EloquentInvoice::find($id);
        if (!$row) {
            return null;
        }

        $paidDollars = 0.0;
        if (isset($row->payments)) {
            foreach ($row->payments as $p) {
                if ($p->status === 'completed') {
                    $paidDollars += (float) $p->amount;
                }
            }
        }

        return new Invoice(
            id: (string) $row->id,
            tenantId: $tenantId ?? '',
            customerId: '',
            jobId: (string) $row->job_id,
            totalAmount: Money::fromDollars((float) $row->total_amount),
            paidAmount: Money::fromDollars($paidDollars),
            status: strtolower((string) $row->status),
            createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
        );
    }

    public function findByJobId(string $jobId, ?string $tenantId = null): ?Invoice
    {
        $row = EloquentInvoice::where('job_id', $jobId)->first();
        if (!$row) {
            return null;
        }

        return new Invoice(
            id: (string) $row->id,
            tenantId: $tenantId ?? '',
            customerId: '',
            jobId: (string) $row->job_id,
            totalAmount: Money::fromDollars((float) $row->total_amount),
            status: strtolower((string) $row->status),
            createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
        );
    }

    public function findOutstanding(?string $tenantId = null): array
    {
        return EloquentInvoice::whereIn('status', ['unpaid', 'UNPAID', 'partially_paid'])
            ->get()
            ->map(function ($row) use ($tenantId) {
                return new Invoice(
                    id: (string) $row->id,
                    tenantId: $tenantId ?? '',
                    customerId: '',
                    jobId: (string) $row->job_id,
                    totalAmount: Money::fromDollars((float) $row->total_amount),
                    status: strtolower((string) $row->status),
                    createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
                );
            })
            ->all();
    }

    public function findAll(?string $tenantId = null, ?string $customerId = null): array
    {
        return EloquentInvoice::orderBy('created_at', 'desc')
            ->get()
            ->map(function ($row) use ($tenantId) {
                return new Invoice(
                    id: (string) $row->id,
                    tenantId: $tenantId ?? '',
                    customerId: '',
                    jobId: (string) $row->job_id,
                    totalAmount: Money::fromDollars((float) $row->total_amount),
                    status: strtolower((string) $row->status),
                    createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
                );
            })
            ->all();
    }

    public function save(Invoice $invoice): void
    {
        EloquentInvoice::updateOrCreate(
            ['id' => $invoice->id],
            [
                'job_id' => $invoice->jobId,
                'total_amount' => $invoice->totalAmount->toDollars(),
                'status' => $invoice->getStatus()->value,
            ]
        );
    }
}
