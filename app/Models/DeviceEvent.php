<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
class DeviceEvent extends Model {
    use HasCanonicalSchema;
 use HasUuids;
 protected $table='device_events';
 protected $guarded=['*'];
 public $timestamps=false;
 protected $casts=['details'=>'array'];
}
