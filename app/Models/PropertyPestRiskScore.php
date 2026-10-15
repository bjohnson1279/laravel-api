<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PropertyPestRiskScore extends Model
{
    use HasCanonicalSchema;
    use HasFactory;

    protected $table = 'property_pest_risk_scores';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    protected $casts = [
        'resurgence_probability' => 'float',
        'weather_risk_factor' => 'float',
        'chemical_decay_factor' => 'float',
        'calculated_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->{$model->getKeyName()})) {
                $model->{$model->getKeyName()} = (string) Str::uuid();
            }
        });
    }

    public function property()
    {
        return $this->belongsTo(Property::class);
    }
}
