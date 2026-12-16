<?php

namespace App\Domains\Comms\Commands;

use Illuminate\Console\Command;
use App\Models\NotificationQueue;
use App\Models\NotificationPreference;
use App\Domains\Comms\Services\NotificationService;
use Exception;

class ProcessNotificationQueue extends Command
{
    protected $signature = 'notifications:process';
    protected $description = 'Process the notification queue';

    public static function isWithinQuietHours($start, $end, ?\DateTimeInterface $now = null): bool
    {
        if (empty($start) || empty($end)) {
            return false;
        }
        $toMins = static function ($val): ?int {
            if ($val instanceof \DateTimeInterface) {
                return ((int) $val->format('H')) * 60 + (int) $val->format('i');
            }
            $parts = explode(':', (string) $val);
            if (count($parts) < 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
                return null;
            }
            return ((int) $parts[0]) * 60 + (int) $parts[1];
        };
        $s = $toMins($start);
        $e = $toMins($end);
        if ($s === null || $e === null || $s === $e) {
            return false;
        }
        $now = $now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $cur = ((int) $now->format('H')) * 60 + (int) $now->format('i');
        return $s < $e ? ($cur >= $s && $cur < $e) : ($cur >= $s || $cur < $e);
    }

    public function handle(NotificationService $notificationService)
    {
        $notifications = NotificationQueue::where('status', 'pending')
            ->orderBy('created_at', 'asc')
            ->limit(50)
            ->get();

        foreach ($notifications as $notification) {
            try {
                $prefs = null;
                if (!empty($notification->customer_id)) {
                    $prefs = NotificationPreference::where('customer_id', $notification->customer_id)->first();
                }

                if ($prefs && self::isWithinQuietHours($prefs->quiet_hours_start ?? null, $prefs->quiet_hours_end ?? null)) {
                    continue;
                }

                $hasCustomer = !empty($notification->customer_id);
                $smsEnabled = $hasCustomer ? ($prefs ? (bool) $prefs->sms_enabled : true) : true;
                $emailEnabled = $hasCustomer ? ($prefs ? (bool) $prefs->email_enabled : true) : true;
                $voiceEnabled = $hasCustomer ? ($prefs ? (bool) $prefs->voice_enabled : false) : true;

                $skipped = false;
                $channel = strtolower((string) ($notification->type ?? $notification->channel ?? ''));

                if ($channel === 'sms') {
                    if ($smsEnabled) {
                        $notificationService->sendSMS($notification->to, $notification->body);
                    } else {
                        $skipped = true;
                    }
                } elseif ($channel === 'email') {
                    if ($emailEnabled) {
                        $notificationService->sendEmail($notification->to, $notification->subject, $notification->body);
                    } else {
                        $skipped = true;
                    }
                } elseif ($channel === 'robocall' || $channel === 'voice') {
                    if ($voiceEnabled) {
                        $notificationService->sendRobocall($notification->to, $notification->body);
                    } else {
                        $skipped = true;
                    }
                }

                if ($skipped) {
                    $notification->update([
                        'status' => 'skipped',
                        'error' => 'Opted out',
                        'sent_at' => now(),
                    ]);
                } else {
                    $notification->update([
                        'status' => 'sent',
                        'sent_at' => now(),
                    ]);
                }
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
