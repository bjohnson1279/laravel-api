<?php
// Generated scalar mapping. SQL commands own business writes.
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCanonicalSchema;
class RecurringExceptionEvent extends Model {
    use HasCanonicalSchema;
    protected $table = 'recurring_exception_events';
    protected $guarded = ['*'];
}
