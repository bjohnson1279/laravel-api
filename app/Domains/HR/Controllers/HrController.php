<?php

namespace App\Domains\HR\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TrainingCourse;
use App\Models\EmployeeCertification;
use App\Models\EmployeeOnboardingTask;
use App\Models\EmployeeDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HrController extends Controller
{
    public function staff(Request $request)
    {
        $staff = User::where('tenant_id',$request->attributes->get('tenant_id'))->where('role', '!=', 'CUSTOMER')
            ->with(['certifications.course', 'commissions'])
            ->orderBy('email', 'asc')
            ->get();
            
        return response()->json($staff);
    }

    public function courses(Request $request)
    {
        return response()->json(TrainingCourse::where('tenant_id',$request->attributes->get('tenant_id'))->get());
    }

    public function certifications(Request $request)
    {
        $tenant = $request->attributes->get('tenant_id');
        abort_unless(User::where('id',$request->userId)->where('tenant_id',$tenant)->exists() && TrainingCourse::where('id',$request->courseId)->where('tenant_id',$tenant)->exists(),404,'User or course not found');
        $cert = EmployeeCertification::create([
            'user_id' => $request->userId,
            'course_id' => $request->courseId,
            'completed_at' => now(),
            'expires_at' => $request->expiresAt ? \Carbon\Carbon::parse($request->expiresAt) : null,
            'status' => 'active'
        ]);
        
        return response()->json($cert->load('course'), 201);
    }

    public function onboardingTasks(Request $request, $userId)
    {
        $tasks = EmployeeOnboardingTask::where('user_id', $userId)->whereHas('user',fn($q)=>$q->where('tenant_id',$request->attributes->get('tenant_id')))
            ->with(['checklist', 'documents'])
            ->get();
            
        return response()->json(['tasks' => $tasks]);
    }

    public function uploadDocument(Request $request)
    {
        $request->validate([
            'file' => 'required|file'
        ]);

        $tenant = $request->attributes->get('tenant_id');
        abort_unless(User::where('id',$request->userId)->where('tenant_id',$tenant)->exists(),404,'User not found');
        abort_if($request->taskId && !EmployeeOnboardingTask::where('id',$request->taskId)->where('user_id',$request->userId)->exists(),404,'Task not found');
        $path = $request->file('file')->store('uploads', 'local');

        $document = EmployeeDocument::create([
            'user_id' => $request->userId,
            'task_id' => $request->taskId ?: null,
            'document_type' => $request->documentType,
            'file_path' => storage_path('app/' . $path)
        ]);

        if ($request->taskId) {
            EmployeeOnboardingTask::where('id', $request->taskId)
                ->update(['status' => 'completed', 'completed_at' => now()]);
        }

        return response()->json(['success' => true, 'document' => $document], 201);
    }
}
