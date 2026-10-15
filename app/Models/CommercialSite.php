<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
// Read mapping. Writes must use commercial_api.
class CommercialSite extends Model {
    use HasCanonicalSchema;
 protected $table='commercial_sites';
 protected $guarded=['*'];
 protected $keyType='string';
 public $incrementing=false;
 public $timestamps=false;
}
