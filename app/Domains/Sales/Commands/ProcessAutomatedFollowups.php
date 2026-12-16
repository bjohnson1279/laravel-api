<?php

namespace App\Domains\Sales\Commands;

use Illuminate\Console\Command;
use App\Models\AutomatedFollowup;
use App\Models\CustomerEmail;
use App\Domains\Comms\Services\NotificationService;
use Exception;

class ProcessAutomatedFollowups extends Command
{
    protected $signature = 'marketing:process-followups';
    protected $description = 'Send due automated marketing follow-up emails';

    public function handle(NotificationService $notificationService)
    {
        $this->info('Running automated follow-ups cron...');

        $pendingFollowups = AutomatedFollowup::where('sent_status', 'pending')
            ->where('scheduled_date', '<=', now())
            ->with(['customer', 'campaign'])
            ->get();

        foreach ($pendingFollowups as $followup) {
            try {
                $emailTarget = CustomerEmail::where('customer_id', $followup->customer_id)
                    ->where('is_primary', true)
                    ->first();

                if ($emailTarget) {
                    $campaignName = $followup->campaign->name ?? 'us';
                    $customerName = $followup->customer->name ?? 'Customer';
                    $notificationService->sendEmail(
                        $emailTarget->email_address,
                        "Follow up from {$campaignName}",
                        "Hello {$customerName},\n\nWe wanted to follow up regarding your recent service.\n\nBest regards,\nYour Servicing Team"
                    );
                    $followup->update(['sent_status' => 'sent']);
                } else {
                    $followup->update(['sent_status' => 'failed']);
                }
            } catch (Exception $e) {
                $followup->update(['sent_status' => 'failed']);
            }
        }

        return 0;
    }
}
