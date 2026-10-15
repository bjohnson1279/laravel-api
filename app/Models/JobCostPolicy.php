<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
// Read mapping. Evidence writes must use profitability_api.
class JobCostPolicy extends Model {
    use HasCanonicalSchema;
 protected $table='job_cost_policies';
 protected $guarded=['*'];
 protected $keyType='string';
 public $incrementing=false;
 protected $casts=['hourly_rate'=>'decimal:2','effective_from'=>'date'];
 public $timestamps=false;
}
