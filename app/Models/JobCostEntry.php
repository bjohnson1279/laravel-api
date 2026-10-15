<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
// Read mapping. Evidence writes must use profitability_api.
class JobCostEntry extends Model {
    use HasCanonicalSchema;
 protected $table='job_cost_entries';
 protected $guarded=['*'];
 protected $keyType='string';
 public $incrementing=false;
 protected $casts=['amount'=>'decimal:2','source_snapshot'=>'array','service_date'=>'date'];
 public $timestamps=false;
}
