<?php
// Generated scalar mapping. SQL commands own business writes.
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCanonicalSchema;
class JobCostRequest extends Model {
    use HasCanonicalSchema;
    protected $table = 'job_cost_requests';
    protected $guarded = ['*'];
}
