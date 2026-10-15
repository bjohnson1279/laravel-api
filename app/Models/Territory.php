<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Territory extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'territories';
    protected $guarded = [];

    protected $casts = [
        'polygon_coordinates' => 'array',
        'quota_target' => 'float',
        'is_active' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function assignedRep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_rep_id');
    }

    public function canvassPins(): HasMany
    {
        return $this->hasMany(CanvassPin::class, 'territory_id');
    }

    public function doNotKnockRecords(): HasMany
    {
        return $this->hasMany(DoNotKnockRecord::class, 'territory_id');
    }
}
