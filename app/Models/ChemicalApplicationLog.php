<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChemicalApplicationLog extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'chemical_application_logs';
    public $timestamps = false; // Uses applied_at instead of default created_at/updated_at

    protected $fillable = [
        'job_id',
        'technician_id',
        'chemical_name',
        'quantity_used',
        'unit',
        'target_pests',
        'weather_conditions',
        'applied_at',
        'photo_url',
        'inventory_item_id',
        'epa_registration_no',
    ];

    protected $casts = [
        'quantity_used' => 'decimal:2',
        'target_pests' => 'array',
        'weather_conditions' => 'array',
        'applied_at' => 'datetime',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
