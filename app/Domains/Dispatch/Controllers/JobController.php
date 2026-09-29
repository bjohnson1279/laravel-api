<?php

namespace App\Domains\Dispatch\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class JobController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Job::with(['customer', 'property', 'technician']);
        
        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tenant_id' => 'required|uuid',
            'customer_id' => 'required|uuid',
            'property_id' => 'required|uuid',
            'scheduled_start' => 'nullable|date',
        ]);

        $validated['status'] = 'draft';

        $job = Job::create($validated);
        
        \App\Services\EventBus::broadcastEvent('job_created', $job->toArray());

        return response()->json($job, 201);
    }

    public function update(Request $request, $id)
    {
        $job = Job::findOrFail($id);
        
        $data = [];
        if ($request->has('technicianId')) $data['technicianId'] = $request->input('technicianId');
        if ($request->has('status')) $data['status'] = $request->input('status');

        if (!empty($data)) {
            $job->update($data);
            \App\Services\EventBus::broadcastEvent('job_updated', $job->toArray());
        }

        return response()->json($job);
    }
}
