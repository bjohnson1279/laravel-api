<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ServiceAgreement extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'service_agreements';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'property_id',
        'cadence',
        'start_date',
        'recurring_amount',
        'pdf_path',
        'status',
        'signature_data',
        'signed_at',
    ];

    protected $casts = [
        'start_date' => 'date',
        'recurring_amount' => 'decimal:2',
        'signature_data' => 'array',
        'signed_at' => 'datetime',
    ];
}
