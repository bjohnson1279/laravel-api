<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
// Writes use catalog_api, never generic request mass assignment.
class CatalogDocument extends Model {
    use HasCanonicalSchema;
 use HasUuids;
 protected $table='catalog_documents';
 protected $guarded=['*'];
 public $timestamps=false;
 protected $hidden=['data'];

}
