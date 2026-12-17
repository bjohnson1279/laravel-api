<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ServiceContract extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'service_contracts';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'property_id',
        'cadence',
        'start_date',
        'end_date',
        'auto_renew',
        'recurring_amount',
        'status',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'auto_renew' => 'boolean',
        'recurring_amount' => 'decimal:2',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function jobs()
    {
        return $this->hasMany(Job::class, 'contract_id');
    }
}
