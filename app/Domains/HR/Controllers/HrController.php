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
    public function staff()
    {
        $staff = User::where('role', '!=', 'CUSTOMER')
            ->with(['certifications.course', 'commissions'])
            ->orderBy('email', 'asc')
            ->get();
            
        return response()->json($staff);
    }

    public function courses()
    {
        return response()->json(TrainingCourse::all());
    }

    public function certifications(Request $request)
    {
        $cert = EmployeeCertification::create([
            'userId' => $request->userId,
            'courseId' => $request->courseId,
            'completedAt' => now(),
            'expiresAt' => $request->expiresAt ? \Carbon\Carbon::parse($request->expiresAt) : null,
            'status' => 'active'
        ]);
        
        return response()->json($cert->load('course'), 201);
    }

    public function onboardingTasks($userId)
    {
        $tasks = EmployeeOnboardingTask::where('userId', $userId)
            ->with(['checklist', 'documents'])
            ->get();
            
        return response()->json(['tasks' => $tasks]);
    }

    public function uploadDocument(Request $request)
    {
        $request->validate([
            'file' => 'required|file'
        ]);

        $path = $request->file('file')->store('uploads', 'local');

        $document = EmployeeDocument::create([
            'userId' => $request->userId,
            'taskId' => $request->taskId ?: null,
            'documentType' => $request->documentType,
            'filePath' => storage_path('app/' . $path)
        ]);

        if ($request->taskId) {
            EmployeeOnboardingTask::where('id', $request->taskId)
                ->update(['status' => 'completed', 'completedAt' => now()]);
        }

        return response()->json(['success' => true, 'document' => $document], 201);
    }
}
