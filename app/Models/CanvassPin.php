<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CanvassPin extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'canvass_pins';
    protected $guarded = [];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'is_do_not_knock' => 'boolean',
    ];

    public function salesRep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_rep_id');
    }

    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class, 'territory_id');
    }
}
