<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrainingCourse extends Model
{
    use HasCanonicalSchema;
    protected $table = 'training_courses';
    use HasFactory;
    protected $guarded = [];
}
