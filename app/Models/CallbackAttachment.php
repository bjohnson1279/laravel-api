<?php
namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
// Writes use the canonical callback commands; guard against generic mass assignment.
class CallbackAttachment extends Model {
    use HasCanonicalSchema;
    use HasUuids;
    protected $table = 'callback_attachments';
    protected $guarded = ['*'];
    public $timestamps = false;
    protected $casts = [];
    protected $hidden = ['data'];
}
