<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
// Writes use the canonical callback commands; guard against generic mass assignment.
class WarrantyPolicyVersion extends Model {
    use HasUuids;
    protected $table = 'warranty_policy_versions';
    protected $guarded = ['*'];
    public $timestamps = false;
    protected $casts = ['covered_pests' => 'array'];
}
