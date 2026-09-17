<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ErpSyncLog extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'erp_sync_logs';

    protected $fillable = [
        'provider',
        'resource_type',
        'resource_id',
        'status',
        'error_message',
        'sync_timestamp',
    ];

    protected $casts = [
        'sync_timestamp' => 'datetime',
    ];
}
