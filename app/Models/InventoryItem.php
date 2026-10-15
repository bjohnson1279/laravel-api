<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryItem extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'inventory_items';

    protected $fillable = [
        'tenant_id',
        'name',
        'sku',
        'quantity',
        'minimum_threshold',
        'unit_cost',
        'location',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'minimum_threshold' => 'integer',
        'unit_cost' => 'decimal:2',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
