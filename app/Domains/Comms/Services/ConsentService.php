<?php

namespace App\Domains\Comms\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Feature #19: records SMS keyword and email unsubscribe consent changes.
 * Every change is written to notification_preferences (what the senders check)
 * and to contact_logs (the dated record of who revoked or gave consent, and how).
 */
class ConsentService
{
    private static function tenantFor(string $customerId): ?string
    {
        $row = DB::table('customers')
            ->join('users', 'users.id', '=', 'customers.user_id')
            ->where('customers.id', $customerId)
            ->select('users.tenant_id')
            ->first();
        return $row->tenant_id ?? null;
    }

    private static function upsertPreferences(string $customerId, array $values): void
    {
        $now = now();
        $updated = DB::table('notification_preferences')
            ->where('customer_id', $customerId)
            ->update($values + ['updated_at' => $now]);
        if ($updated === 0 && !DB::table('notification_preferences')->where('customer_id', $customerId)->exists()) {
            DB::table('notification_preferences')->insert($values + [
                'id' => (string) Str::uuid(),
                'customer_id' => $customerId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private static function log(string $tenantId, string $customerId, string $channel, string $summary): void
    {
        DB::table('contact_logs')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'customer_id' => $customerId,
            'channel' => $channel,
            'direction' => 'INBOUND',
            'summary' => $summary,
            'chronological_timestamp' => now(),
        ]);
    }

    /**
     * Applies STOP / START from an inbound SMS to every customer that uses the
     * sending number, across tenants: a STOP to a shared Twilio number revokes
     * consent for that number everywhere. Returns the affected customer ids.
     */
    public static function applySmsKeyword(string $phoneNumber, string $action, string $keyword): array
    {
        $optIn = $action === OptOut::OPT_IN;
        $affected = [];

        return DB::transaction(function () use ($phoneNumber, $optIn, $keyword, &$affected) {
            $phones = DB::table('customer_phones')->where('phone_number', $phoneNumber)->get();
            foreach ($phones as $phone) {
                $tenantId = self::tenantFor($phone->customer_id);
                if (!$tenantId) continue;

                $now = now();
                self::upsertPreferences($phone->customer_id, $optIn
                    ? ['sms_enabled' => true, 'tcpa_consent_date' => $now]
                    : ['sms_enabled' => false, 'opt_out_timestamp' => $now]);
                DB::table('customer_phones')->where('id', $phone->id)->update(['receives_sms' => $optIn]);
                $verb = $optIn ? 'opt-in' : 'opt-out';
                self::log($tenantId, $phone->customer_id, 'SMS', "SMS {$verb}: customer replied \"{$keyword}\" from {$phoneNumber}");
                $affected[] = $phone->customer_id;
            }
            return $affected;
        });
    }

    /** Turns off email for a customer. Idempotent: a repeat click changes nothing. */
    public static function unsubscribeEmail(string $customerId): bool
    {
        $tenantId = self::tenantFor($customerId);
        if (!$tenantId) return false;

        $prefs = DB::table('notification_preferences')->where('customer_id', $customerId)->first();
        if ($prefs && $prefs->email_enabled !== null && !$prefs->email_enabled) return true;

        DB::transaction(function () use ($customerId, $tenantId) {
            self::upsertPreferences($customerId, ['email_enabled' => false, 'opt_out_timestamp' => now()]);
            self::log($tenantId, $customerId, 'EMAIL', 'Email opt-out: customer used the one-click unsubscribe link');
        });
        return true;
    }

    /**
     * Whether a customer accepts a channel. SMS and email default on, voice
     * (prerecorded calls) defaults off, as in notification_preferences.
     */
    public static function channelAllowed(?string $customerId, string $channel): bool
    {
        $defaults = ['SMS' => ['sms_enabled', true], 'EMAIL' => ['email_enabled', true], 'VOICE' => ['voice_enabled', false]];
        if (!isset($defaults[$channel])) return true;
        [$column, $default] = $defaults[$channel];
        if (!$customerId) return $default;
        $value = DB::table('notification_preferences')->where('customer_id', $customerId)->value($column);
        return $value === null ? $default : (bool) $value;
    }
}
