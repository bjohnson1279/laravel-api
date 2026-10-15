<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Job extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'jobs';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'property_id',
        'technician_id',
        'contract_id',
        'status',
        'scheduled_start',
        'scheduled_end',
        'actual_arrival',
        'actual_departure',
        'drive_time_minutes',
        'on_site_time_minutes',
        'required_skills',
        'warranty_policy_id',
    ];

    protected $casts = [
        'scheduled_start' => 'datetime',
        'scheduled_end' => 'datetime',
        'actual_arrival' => 'datetime',
        'actual_departure' => 'datetime',
        'drive_time_minutes' => 'integer',
        'on_site_time_minutes' => 'integer',
        'required_skills' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ServiceContract::class);
    }
}
