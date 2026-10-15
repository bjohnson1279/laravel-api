<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasCanonicalSchema;
    protected $table = 'notifications';
    use HasFactory;
    protected $guarded = [];
}
