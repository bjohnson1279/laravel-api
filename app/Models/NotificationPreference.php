<?php
// Generated scalar mapping. SQL commands own business writes.
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCanonicalSchema;
class NotificationPreference extends Model {
    use HasCanonicalSchema;
    protected $table = 'notification_preferences';
    protected $guarded = ['*'];
}
