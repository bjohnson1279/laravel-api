<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrder extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'purchase_orders';

    protected $fillable = [
        'tenant_id',
        'item_id',
        'quantity',
        'status',
        'expected_delivery_date',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'expected_delivery_date' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }
}
