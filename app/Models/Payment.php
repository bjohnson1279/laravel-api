<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'payments';

    protected $fillable = [
        'invoice_id',
        'customer_id',
        'amount',
        'method',
        'status',
        'external_transaction_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];
}
