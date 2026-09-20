<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $guarded = [];
    protected $hidden = ['password', 'remember_token'];

    public function certifications()
    {
        return $this->hasMany(EmployeeCertification::class);
    }

    public function commissions()
    {
        return $this->hasMany(Commission::class, 'salesRepId');
    }
}
