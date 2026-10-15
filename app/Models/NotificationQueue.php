<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NotificationQueue extends Model
{
    use HasCanonicalSchema;
    use HasFactory;
    protected $guarded = [];
    protected $table = 'notification_queue';
}
