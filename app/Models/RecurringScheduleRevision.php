<?php
// Generated scalar mapping. SQL commands own business writes.
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCanonicalSchema;
class RecurringScheduleRevision extends Model {
    use HasCanonicalSchema;
    protected $table = 'recurring_schedule_revisions';
    protected $guarded = ['*'];
}
