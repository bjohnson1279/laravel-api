<?php

namespace App\Domains\CRM\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Feature #20: automated post-service NPS surveys and the NPS factor for churn scoring.
 *
 * The rules (one survey per job, one per customer every 30 days, #19 SMS/email
 * opt-outs, 7-day expiry, send 1 hour after completion, promoter +10 / passive 0 /
 * detractor -20) live in the shared SQL functions queue_post_service_survey and
 * customer_nps_signal (shared/database/057_post_service_nps.sql) so all four
 * backends behave the same.
 */
class PostServiceSurvey
{
    /**
     * Queues the survey for a job that was just completed. Never throws: a survey
     * problem must not fail the job update. Returns the survey id, or null when
     * nothing was queued (opted out, already surveyed, or CUSTOMER_PORTAL_URL unset).
     */
    public static function queueForJob(?string $jobId): ?string
    {
        $portalUrl = getenv('CUSTOMER_PORTAL_URL') ?: ($_ENV['CUSTOMER_PORTAL_URL'] ?? null);
        if (!$portalUrl || !$jobId) {
            return null;
        }
        try {
            $row = DB::selectOne(
                'SELECT queue_post_service_survey(CAST(? AS uuid), CAST(? AS text)) AS id',
                [$jobId, $portalUrl]
            );
            return $row && $row->id ? (string) $row->id : null;
        } catch (\Throwable $e) {
            Log::error("Post-service survey was not queued for job {$jobId}: {$e->getMessage()}");
            return null;
        }
    }

    /** Latest NPS answer from the last 365 days as a health-score factor, or null. Never throws. */
    public static function npsSignal(string $customerId): ?array
    {
        try {
            $row = DB::selectOne('SELECT customer_nps_signal(CAST(? AS uuid)) AS signal', [$customerId]);
        } catch (\Throwable $e) {
            Log::error("NPS signal unavailable for customer {$customerId}: {$e->getMessage()}");
            return null;
        }
        $signal = $row->signal ?? null;
        if (is_string($signal)) {
            $signal = json_decode($signal, true);
        }
        if (!is_array($signal) || !is_numeric($signal['adjustment'] ?? null)) {
            return null;
        }
        return $signal;
    }
}
