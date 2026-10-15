<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerTechnicianRestriction extends Model
{
    use HasCanonicalSchema;
    protected $table = 'customer_technician_restrictions';
    use HasFactory;
    protected $guarded = [];
}
