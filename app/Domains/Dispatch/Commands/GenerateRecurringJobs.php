<?php

namespace App\Domains\Dispatch\Commands;

use Illuminate\Console\Command;
use App\Models\ServiceContract;
use App\Models\Job;
use App\Models\NotificationQueue;
use App\Models\CustomerEmail;
use Carbon\Carbon;
use Illuminate\Support\Str;

class GenerateRecurringJobs extends Command
{
    protected $signature = 'jobs:generate';
    protected $description = 'Generate daily recurring jobs based on active service contracts';

    public function handle()
    {
        $this->info('Running daily job generation cron...');
        $now = Carbon::now();
        $horizonDate = Carbon::now()->addDays(30);

        $activeContracts = ServiceContract::with('customer')->where('status', 'active')->get();

        foreach ($activeContracts as $contract) {
            $nextServiceDate = Carbon::parse($contract->start_date);
            
            while ($nextServiceDate->lt($now->startOfDay())) {
                switch ($contract->cadence) {
                    case 'MONTHLY':
                        $nextServiceDate->addMonth();
                        break;
                    case 'BI_MONTHLY':
                        $nextServiceDate->addMonths(2);
                        break;
                    case 'QUARTERLY':
                        $nextServiceDate->addMonths(3);
                        break;
                    case 'SEMI_ANNUALLY':
                        $nextServiceDate->addMonths(6);
                        break;
                    case 'ANNUALLY':
                        $nextServiceDate->addYear();
                        break;
                    case 'ONE_TIME':
                    default:
                        $nextServiceDate->addYears(99); // won't trigger
                        break;
                }
            }

            if ($nextServiceDate->lte($horizonDate)) {
                $startOfDay = $nextServiceDate->copy()->startOfDay();
                $endOfDay = $nextServiceDate->copy()->endOfDay();

                $existingJob = Job::where('contract_id', $contract->id)
                    ->whereBetween('scheduled_start', [$startOfDay, $endOfDay])
                    ->first();

                if (!$existingJob) {
                    $newJob = Job::create([
                        'id' => Str::uuid(),
                        'tenant_id' => $contract->tenant_id,
                        'customer_id' => $contract->customer_id,
                        'property_id' => $contract->property_id,
                        'contract_id' => $contract->id,
                        'status' => 'scheduled',
                        'scheduled_start' => $startOfDay,
                        'created_at' => Carbon::now(),
                        'updated_at' => Carbon::now(),
                    ]);

                    $emailTarget = CustomerEmail::where('customer_id', $contract->customer_id)
                        ->where('is_primary', true)
                        ->first();
                    
                    $contactTarget = $emailTarget ? $emailTarget->email_address : $contract->customer->name;

                    NotificationQueue::create([
                        'id' => Str::uuid(),
                        'tenant_id' => $contract->tenant_id,
                        'customer_id' => $contract->customer_id,
                        'job_id' => $newJob->id,
                        'channel' => 'EMAIL',
                        'contact_target' => $contactTarget,
                        'message_content' => 'A new service job has been scheduled for ' . $startOfDay->toDateString(),
                        'status' => 'pending',
                        'scheduled_for' => Carbon::now(),
                        'created_at' => Carbon::now(),
                    ]);

                    $this->info('Generated job ' . $newJob->id . ' for contract ' . $contract->id);
                }
            }
        }
    }
}
