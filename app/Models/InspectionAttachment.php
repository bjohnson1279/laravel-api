<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
// Domain writes use inspection_api; never bind request bodies to these models.
class InspectionAttachment extends Model {
    use HasCanonicalSchema;
 use HasUuids;
 protected $table='inspection_attachments';
 protected $guarded=['*'];
 public $timestamps=false;
 protected $hidden=['data'];
}
