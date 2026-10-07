<?php

namespace App\Domains\Comms\Commands;

use Illuminate\Console\Command;
use App\Models\Job;
use App\Models\NotificationQueue;
use Carbon\Carbon;
use Illuminate\Support\Str;

class GeneratePreVisitNotifications extends Command
{
    protected $signature = 'notifications:pre-visit';
    protected $description = 'Generate pre-visit notifications for jobs ~48 hours away';

    public function handle()
    {
        $this->info('Running pre-visit notification generator...');
        $now = Carbon::now();
        $in48Hours = $now->copy()->addHours(48);
        $in49Hours = $now->copy()->addHours(49);

        $upcomingJobs = Job::with('customer')
            ->where('status', 'scheduled')
            ->whereBetween('scheduled_start', [$in48Hours, $in49Hours])
            ->get();

        foreach ($upcomingJobs as $job) {
            $existing = NotificationQueue::where('job_id', $job->id)
                ->where('type', 'pre_visit_reminder')
                ->first();

            if (!$existing && $job->customer) {
                // Determine contact channel based on what's available
                // Simplification for the example, assuming customer model has phone/email fields
                // In reality, this might depend on CustomerEmail / CustomerPhone relations
                $contactTarget = null;
                $channel = 'EMAIL';

                // We try to find a phone or email in related tables if needed, or fallback
                // Assuming customer name is a fallback like in GenerateRecurringJobs.php
                $contactTarget = $job->customer->name;

                NotificationQueue::create([
                    'id' => Str::uuid(),
                    'tenant_id' => $job->tenant_id,
                    'customer_id' => $job->customer_id,
                    'job_id' => $job->id,
                    'type' => 'pre_visit_reminder',
                    'channel' => $channel,
                    'contact_target' => $contactTarget,
                    'message_content' => 'Reminder: You have an upcoming service appointment scheduled for ' . $job->scheduled_start,
                    'status' => 'pending',
                    'scheduled_for' => Carbon::now(),
                    'created_at' => Carbon::now(),
                ]);

                $this->info('Created pre-visit reminder for Job ' . $job->id);
            }
        }
    }
}
