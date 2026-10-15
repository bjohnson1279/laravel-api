<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ServiceAgreement extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'service_agreements';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'property_id',
        'cadence',
        'start_date',
        'recurring_amount',
        'pdf_url',
        'signature_svg',
        'status',
        'signed_at',
    ];

    protected $casts = [
        'start_date' => 'date',
        'recurring_amount' => 'decimal:2',
        'signed_at' => 'datetime',
    ];
}
