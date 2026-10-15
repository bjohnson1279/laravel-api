<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerEmail extends Model
{
    use HasCanonicalSchema;
    protected $table = 'customer_emails';
    use HasFactory;
    protected $guarded = [];
}
