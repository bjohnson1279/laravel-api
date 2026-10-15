<?php
// Generated scalar mapping. SQL commands own business writes.
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCanonicalSchema;
class AuditLog extends Model {
    use HasCanonicalSchema;
    protected $table = 'audit_logs';
    protected $guarded = ['*'];
}
