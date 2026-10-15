<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasCanonicalSchema;
    protected $table = 'customers';
    use HasFactory;
    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
    
    public function properties()
    {
        return $this->hasMany(Property::class);
    }

    public function contracts()
    {
        return $this->hasMany(ServiceContract::class);
    }

    public function jobs()
    {
        return $this->hasMany(Job::class);
    }

    public function contactLogs()
    {
        return $this->hasMany(ContactLog::class);
    }

    public function internalNotes()
    {
        return $this->hasMany(InternalNote::class);
    }

    public function healthScore()
    {
        return $this->hasMany(CustomerHealthScore::class);
    }
}
