<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
// Writes use the canonical callback commands; guard against generic mass assignment.
class CallbackVisit extends Model {
    use HasCanonicalSchema;
    use HasUuids;
    protected $table = 'callback_visits';
    protected $guarded = ['*'];
    public $timestamps = false;
    protected $casts = ['follow_up' => 'boolean', 'outcome_at' => 'datetime', 'material_cost' => 'decimal:2', 'labor_rate_snapshot' => 'decimal:2'];
}
