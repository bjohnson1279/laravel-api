<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use HasCanonicalSchema;
    protected $table = 'invoices';
    use HasFactory;
    protected $guarded = [];

    public function job()
    {
        return $this->belongsTo(Job::class);
    }
}
