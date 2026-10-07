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

    public function calendar(Request $request): JsonResponse
    {
        $query = Job::with(['customer', 'property'])->whereNotNull('scheduled_start');
        
        if ($request->has('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }

        $jobs = $query->get();

        $calendarEvents = $jobs->map(function ($job) {
            $color = '#3b82f6';
            if ($job->status === 'completed' || $job->status === 'invoiced') {
                $color = '#10b981';
            } elseif ($job->status === 'in_progress') {
                $color = '#f59e0b';
            } elseif ($job->status === 'cancelled') {
                $color = '#ef4444';
            }

            $end = $job->scheduled_end;
            if (!$end && $job->scheduled_start) {
                // Carbon object
                $end = \Carbon\Carbon::parse($job->scheduled_start)->addHour();
            }

            return [
                'id' => $job->id,
                'title' => ($job->customer->name ?? 'Unknown') . ' - ' . ($job->property->address ?? 'Unknown'),
                'start' => $job->scheduled_start,
                'end' => $end,
                'status' => $job->status,
                'color' => $color,
            ];
        });

        return response()->json($calendarEvents);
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

    public function clockIn($id)
    {
        $job = Job::findOrFail($id);
        $job->update([
            'actual_arrival' => now(),
            'status' => 'in_progress',
        ]);
        
        \App\Services\EventBus::broadcastEvent('job_assigned', $job->toArray());

        return response()->json($job);
    }

    public function clockOut($id)
    {
        $job = Job::findOrFail($id);
        
        $actualDeparture = now();
        $onSiteTimeMinutes = 0;

        if ($job->actual_arrival) {
            $onSiteTimeMinutes = $job->actual_arrival->diffInMinutes($actualDeparture);
        }

        $job->update([
            'actual_departure' => $actualDeparture,
            'on_site_time_minutes' => $onSiteTimeMinutes,
            'status' => 'completed',
        ]);

        return response()->json($job);
    }
}
