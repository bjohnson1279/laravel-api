<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Technician extends Model
{
    use HasCanonicalSchema;
    use HasFactory, HasUuids;

    protected $table = 'technicians';

    protected $fillable = [
        'user_id',
        'skills',
        'status',
        'current_location_lat',
        'current_location_lng',
    ];

    protected $casts = [
        'skills' => 'array',
        'current_location_lat' => 'decimal:7',
        'current_location_lng' => 'decimal:7',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
