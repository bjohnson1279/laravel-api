<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasCanonicalSchema;
    protected $table = 'users';
    use HasFactory, Notifiable;

    protected $guarded = [];
    protected $hidden = ['password', 'password_hash', 'remember_token'];

    public function certifications()
    {
        return $this->hasMany(EmployeeCertification::class);
    }

    public function commissions()
    {
        return $this->hasMany(Commission::class, 'sales_rep_id');
    }
}
