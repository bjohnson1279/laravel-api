<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
// Read mapping. Writes must use commercial_api.
class CommercialEvent extends Model {
    use HasCanonicalSchema;
 protected $table='commercial_events';
 protected $guarded=['*'];
 protected $keyType='string';
 public $incrementing=false;
 public $timestamps=false;
 protected $casts=['details'=>'array'];
}
