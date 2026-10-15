<?php
// Generated scalar mapping. SQL commands own business writes.
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCanonicalSchema;
class ApiUsageMetric extends Model {
    use HasCanonicalSchema;
    protected $table = 'api_usage_metrics';
    protected $guarded = ['*'];
}
