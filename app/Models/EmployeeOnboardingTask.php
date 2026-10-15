<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmployeeOnboardingTask extends Model
{
    use HasCanonicalSchema;
    protected $table = 'employee_onboarding_tasks';
    use HasFactory;
    protected $guarded = [];

    public function checklist()
    {
        return $this->belongsTo(OnboardingChecklist::class, 'checklistId');
    }

    public function documents()
    {
        return $this->hasMany(EmployeeDocument::class, 'taskId');
    }
}
