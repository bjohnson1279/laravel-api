<?php

namespace App\Infrastructure\Sales;

use App\Domain\Billing\ValueObjects\Money;
use App\Domain\Sales\Contracts\TerritoryRepositoryInterface;
use App\Domain\Sales\Entities\Territory as DomainTerritory;
use App\Domain\Sales\ValueObjects\TerritoryPolygon;
use App\Models\Territory as EloquentTerritory;
use DateTimeImmutable;

class EloquentTerritoryRepository implements TerritoryRepositoryInterface
{
    public function findById(string $id, ?string $tenantId = null): ?DomainTerritory
    {
        $query = EloquentTerritory::where('id', $id);
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        $row = $query->first();
        if (!$row) {
            return null;
        }

        return $this->mapToDomain($row);
    }

    public function findAll(?string $tenantId = null): array
    {
        $query = EloquentTerritory::query();
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        return $query->orderBy('created_at', 'desc')->get()->map(
            fn($row) => $this->mapToDomain($row)
        )->all();
    }

    public function save(DomainTerritory $territory): void
    {
        $coords = array_map(fn($c) => ['lat' => $c->lat, 'lng' => $c->lng], $territory->getPolygon()->coordinates);

        EloquentTerritory::updateOrCreate(
            ['id' => $territory->id],
            [
                'tenant_id' => $territory->tenantId,
                'name' => $territory->getName(),
                'description' => $territory->getDescription(),
                'assigned_rep_id' => $territory->getAssignedRepId(),
                'color' => $territory->getColor(),
                'polygon_coordinates' => $coords,
                'quota_target' => $territory->getQuotaTarget()->toDollars(),
                'is_active' => $territory->isActive(),
            ]
        );
    }

    private function mapToDomain(EloquentTerritory $row): DomainTerritory
    {
        $rawCoords = is_array($row->polygon_coordinates)
            ? $row->polygon_coordinates
            : (json_decode($row->polygon_coordinates ?? '[]', true) ?: []);

        $polygon = new TerritoryPolygon($rawCoords ?: [[0, 0], [0, 1], [1, 1]]);

        return new DomainTerritory(
            id: (string)$row->id,
            tenantId: (string)$row->tenant_id,
            name: (string)$row->name,
            polygon: $polygon,
            description: $row->description ? (string)$row->description : null,
            assignedRepId: $row->assigned_rep_id ? (string)$row->assigned_rep_id : null,
            color: $row->color ? (string)$row->color : null,
            quotaTarget: Money::fromDollars((float)($row->quota_target ?? 0)),
            isActive: (bool)($row->is_active ?? true),
            createdAt: $row->created_at ? new DateTimeImmutable($row->created_at) : null
        );
    }
}
