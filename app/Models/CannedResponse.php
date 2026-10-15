<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Model;

class CannedResponse extends Model
{
    use HasCanonicalSchema;
    protected $table = 'canned_responses';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'id',
        'tenant_id',
        'shortcut',
        'title',
        'category',
        'content',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
