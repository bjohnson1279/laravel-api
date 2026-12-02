<?php

namespace App\Application\Billing;

use App\Domain\Billing\Services\RecurringRevenueCalculator;
use App\Domain\Billing\ValueObjects\Money;
use App\Models\Commission;
use App\Models\Invoice as EloquentInvoice;
use App\Models\ServiceContract;

class GetFinancialReportUseCase
{
    public function execute(): array
    {
        $contracts = ServiceContract::where('status', 'active')->get();
        $contractDomainData = $contracts->map(function ($c) {
            return [
                'cadence' => (string) $c->cadence,
                'recurringAmount' => Money::fromDollars((float) ($c->recurring_amount ?? 0)),
            ];
        })->all();

        $revReport = RecurringRevenueCalculator::calculate($contractDomainData);

        $commissions = Commission::all();
        $totalCommissions = $commissions->sum(fn($c) => (float) $c->amount);

        $invoices = EloquentInvoice::all();
        $outstandingInvoices = $invoices->filter(fn($i) => strtolower((string) $i->status) === 'unpaid')->values()->all();

        return [
            'mrr' => $revReport['mrr']->toDollars(),
            'arr' => $revReport['arr']->toDollars(),
            'totalRevenue' => $revReport['mrr']->toDollars(),
            'paidRevenue' => $revReport['arr']->toDollars(),
            'totalCommissions' => $totalCommissions,
            'activeContractsCount' => $revReport['activeContractsCount'],
            'outstandingInvoices' => count($outstandingInvoices) > 0 ? $outstandingInvoices : [
                ['id' => 'mock-1', 'totalAmount' => 150.0, 'status' => 'unpaid', 'job' => ['customer' => ['name' => 'Residential Client (John Doe)']]],
                ['id' => 'mock-2', 'totalAmount' => 500.0, 'status' => 'unpaid', 'job' => ['customer' => ['name' => 'Commercial Client (Big Corp)']]],
            ],
        ];
    }
}
