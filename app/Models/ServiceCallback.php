<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
// Writes use the canonical callback commands; guard against generic mass assignment.
class ServiceCallback extends Model {
    use HasCanonicalSchema;
    use HasUuids;
    protected $table = 'service_callbacks';
    protected $guarded = ['*'];
    public $timestamps = false;
    protected $casts = ['policy_snapshot' => 'array', 'reported_at' => 'datetime', 'resolved_at' => 'datetime'];
}
