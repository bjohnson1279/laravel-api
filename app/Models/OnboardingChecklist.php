<?php

namespace App\Models;

use App\Models\Concerns\HasCanonicalSchema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OnboardingChecklist extends Model
{
    use HasCanonicalSchema;
    protected $table = 'onboarding_checklists';
    use HasFactory;
    protected $guarded = [];
}
