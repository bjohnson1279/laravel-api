<?php

namespace App\Domains\Comms\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Domains\Comms\Services\ConsentService;
use App\Domains\Comms\Services\NotificationService;
use Throwable;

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
        $notifications = DB::table('notification_queue')
            ->where('status', 'pending')
            ->where('scheduled_for', '<=', now())
            ->orderBy('scheduled_for')
            ->limit(50)
            ->get();

        foreach ($notifications as $notification) {
            // Claim the row so an overlapping run does not send it twice.
            $claimed = DB::table('notification_queue')
                ->where('id', $notification->id)
                ->where('status', 'pending')
                ->update(['status' => 'processing']);
            if ($claimed === 0) continue;

            if (!empty($notification->customer_id)) {
                $prefs = DB::table('notification_preferences')
                    ->where('customer_id', $notification->customer_id)
                    ->first();
                if ($prefs && self::isWithinQuietHours($prefs->quiet_hours_start ?? null, $prefs->quiet_hours_end ?? null)) {
                    DB::table('notification_queue')
                        ->where('id', $notification->id)
                        ->update(['status' => 'pending']);
                    continue;
                }
            }

            // Honor notification_preferences: opted-out channels are skipped, not sent.
            if (!ConsentService::channelAllowed($notification->customer_id, $notification->channel)) {
                $this->finish($notification->id, 'skipped', 'Opted out');
                continue;
            }

            try {
                if ($notification->channel === 'SMS') {
                    $notificationService->sendSMS($notification->contact_target, $notification->message_content);
                } elseif ($notification->channel === 'EMAIL') {
                    $notificationService->sendEmail($notification->contact_target, 'Servicing CRM Update', $notification->message_content, null, $notification->customer_id);
                } elseif ($notification->channel === 'VOICE') {
                    $notificationService->sendRobocall($notification->contact_target, $notification->message_content);
                }
                $this->finish($notification->id, 'completed', null);
            } catch (Throwable $e) {
                $this->finish($notification->id, 'failed', $e->getMessage());
            }
        }

        return 0;
    }

    private function finish(string $id, string $status, ?string $error): void
    {
        DB::table('notification_queue')->where('id', $id)->update([
            'status' => $status,
            'error_log' => $error,
            'processed_at' => now(),
        ]);
    }
}
