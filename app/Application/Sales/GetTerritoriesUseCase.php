<?php

namespace App\Application\Sales;

use App\Domain\Billing\ValueObjects\Money;
use App\Domain\Sales\Services\TerritoryPerformanceCalculator;
use App\Models\Territory;

class GetTerritoriesUseCase
{
    public function execute(?string $tenantId = null): array
    {
        $query = Territory::with(['assignedRep', 'canvassPins', 'doNotKnockRecords'])->orderBy('created_at', 'desc');
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        $territories = $query->get();

        return $territories->map(function ($t) {
            $totalPins = $t->canvassPins->count();
            $pitched = $t->canvassPins->filter(fn($p) => strtoupper((string)$p->status) === 'PITCHED')->count();
            $sold = $t->canvassPins->filter(fn($p) => strtoupper((string)$p->status) === 'SOLD')->count();
            $notHome = $t->canvassPins->filter(fn($p) => strtoupper((string)$p->status) === 'NOT_HOME')->count();
            $notInterested = $t->canvassPins->filter(fn($p) => strtoupper((string)$p->status) === 'NOT_INTERESTED')->count();
            $dnkCount = $t->canvassPins->filter(fn($p) => (bool)$p->is_do_not_knock)->count() + $t->doNotKnockRecords->count();

            $stats = TerritoryPerformanceCalculator::calculate(
                $totalPins,
                $pitched,
                $sold,
                $notHome,
                $notInterested,
                $dnkCount,
                Money::fromDollars((float)($t->quota_target ?? 0))
            );

            return [
                'id' => (string)$t->id,
                'name' => $t->name,
                'description' => $t->description,
                'assignedRepId' => $t->assigned_rep_id,
                'assignedRep' => $t->assignedRep ? [
                    'id' => (string)$t->assignedRep->id,
                    'email' => $t->assignedRep->email,
                ] : null,
                'color' => $t->color,
                'polygonCoordinates' => $t->polygon_coordinates,
                'quotaTarget' => (float)($t->quota_target ?? 0),
                'isActive' => (bool)$t->is_active,
                'stats' => $stats,
            ];
        })->all();
    }
}
