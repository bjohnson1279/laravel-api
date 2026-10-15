<?php
// Generated scalar mapping. SQL commands own business writes.
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCanonicalSchema;
class DeviceRequest extends Model {
    use HasCanonicalSchema;
    protected $table = 'device_requests';
    protected $guarded = ['*'];
}
