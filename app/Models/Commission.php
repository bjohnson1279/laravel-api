<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Commission extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'commissions';

    protected $fillable = [
        'tenant_id',
        'sales_rep_id',
        'job_id',
        'amount',
        'type',
        'is_clawed_back',
        'clawback_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'is_clawed_back' => 'boolean',
    ];
}
