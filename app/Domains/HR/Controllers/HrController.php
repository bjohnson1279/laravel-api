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

    public function downloadDocument(Request $request, string $id)
    {
        $doc=EmployeeDocument::where('id',$id)->whereHas('user',fn($q)=>$q->where('tenant_id',$request->attributes->get('tenant_id')))->first();
        abort_unless($doc,404,'Document not found');
        $file=realpath($doc->file_path); $allowed=false;
        foreach ([storage_path('app/private/uploads'),storage_path('app/uploads')] as $root) {
            $root=realpath($root);
            if ($root && $file && str_starts_with($file,$root.DIRECTORY_SEPARATOR)) $allowed=true;
        }
        abort_unless($allowed && is_file($file),404,'Document not found');
        return response()->download($file,basename($file),['Cache-Control'=>'no-store']);
    }

    public function uploadDocument(Request $request)
    {
        $request->validate([
            'file' => 'required_without:document|nullable|file|max:10240',
            'document' => 'required_without:file|nullable|file|max:10240'
        ]);

        $tenant = $request->attributes->get('tenant_id');
        abort_unless(User::where('id',$request->userId)->where('tenant_id',$tenant)->exists(),404,'User not found');
        abort_if($request->taskId && !EmployeeOnboardingTask::where('id',$request->taskId)->where('user_id',$request->userId)->exists(),404,'Task not found');
        $path = ($request->file('document') ?? $request->file('file'))->store('uploads', 'local');

        $document = EmployeeDocument::create([
            'user_id' => $request->userId,
            'task_id' => $request->taskId ?: null,
            'document_type' => $request->documentType,
            'file_path' => Storage::disk('local')->path($path)
        ]);

        if ($request->taskId) {
            EmployeeOnboardingTask::where('id', $request->taskId)
                ->update(['status' => 'completed', 'completed_at' => now()]);
        }

        return response()->json(['success' => true, 'document' => $document], 201);
    }
}
