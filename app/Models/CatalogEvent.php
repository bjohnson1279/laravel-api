<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
// Writes use catalog_api, never generic request mass assignment.
class CatalogEvent extends Model {
    use HasCanonicalSchema;
 use HasUuids;
 protected $table='catalog_events';
 protected $guarded=['*'];
 public $timestamps=false;
 protected $casts=['details'=>'array'];
}
