<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
// Read mapping. Evidence writes must use profitability_api.
class JobCostSettingsEvent extends Model {
    use HasCanonicalSchema;
 protected $table='job_cost_settings_events';
 protected $guarded=['*'];
 protected $keyType='string';
 public $incrementing=false;
 protected $casts=['settings'=>'array'];
 public $timestamps=false;
}
