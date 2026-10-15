<?php
// Generated scalar mapping. SQL commands own business writes.
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\HasCanonicalSchema;
class Survey extends Model {
    use HasCanonicalSchema;
    protected $table = 'surveys';
    protected $guarded = ['*'];
}
