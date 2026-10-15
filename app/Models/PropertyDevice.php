<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
class PropertyDevice extends Model {
    use HasCanonicalSchema;
 use HasUuids;
 protected $table='property_devices';
 protected $guarded=['*'];
 public $timestamps=false;
 protected $casts=['historical_installation'=>'boolean'];
}
