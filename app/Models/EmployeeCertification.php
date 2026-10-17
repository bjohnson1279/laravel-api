<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmployeeCertification extends Model
{
    use HasCanonicalSchema;
    protected $table = 'employee_certifications';
    use HasFactory;
    protected $guarded = [];

    public function course()
    {
        return $this->belongsTo(TrainingCourse::class, 'course_id');
    }
}
