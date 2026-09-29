<?php

namespace App\Domains\Comms\Commands;

use Illuminate\Console\Command;
use App\Models\NotificationQueue;
use App\Domains\Comms\Services\NotificationService;
use Exception;

class ProcessNotificationQueue extends Command
{
    protected $signature = 'notifications:process';
    protected $description = 'Process the notification queue';

    public function handle(NotificationService $notificationService)
    {
        $notifications = NotificationQueue::where('status', 'pending')
            ->orderBy('created_at', 'asc')
            ->limit(50)
            ->get();

        foreach ($notifications as $notification) {
            try {
                if ($notification->type === 'sms') {
                    $notificationService->sendSMS($notification->to, $notification->body);
                } elseif ($notification->type === 'email') {
                    $notificationService->sendEmail($notification->to, $notification->subject, $notification->body);
                } elseif ($notification->type === 'robocall') {
                    $notificationService->sendRobocall($notification->to, $notification->body);
                }

                $notification->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                ]);
            } catch (Exception $e) {
                $notification->update([
                    'status' => 'failed',
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return 0;
    }
}
