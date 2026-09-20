<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CanvassPin extends Model
{
    use HasFactory;
    protected $guarded = [];

    public function salesRep()
    {
        return $this->belongsTo(User::class, 'salesRepId');
    }
}
