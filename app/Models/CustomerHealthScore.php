<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CustomerHealthScore extends Model
{
    use HasCanonicalSchema;
    protected $table = 'customer_health_scores';
    public $timestamps = false;
    protected $guarded = [];

    protected $casts = [
        'id' => 'string',
        'customer_id' => 'string',
        'factors' => 'array',
        'calculated_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }
        });
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
