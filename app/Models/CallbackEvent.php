<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
// Writes use the canonical callback commands; guard against generic mass assignment.
class CallbackEvent extends Model {
    use HasUuids;
    protected $table = 'callback_events';
    protected $guarded = ['*'];
    public $timestamps = false;
    protected $casts = ['details' => 'array'];
}
