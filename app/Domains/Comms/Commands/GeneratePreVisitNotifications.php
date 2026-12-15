<?php

namespace App\Domains\Comms\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Feature #24: 48-hour and same-day visit reminders and service completed notices.
 * The rules (tenant switches, #19 opt-outs, quiet hours, once per visit) live in the
 * shared queue_visit_reminders() SQL from migration 059, which all four backends call.
 */
class GeneratePreVisitNotifications extends Command
{
    protected $signature = 'notifications:pre-visit';
    protected $description = 'Queue visit reminders and service completed notices';

    public function handle()
    {
        try {
            $row = DB::selectOne('SELECT queue_visit_reminders() AS result');
            $queued = is_string($row->result ?? null) ? $row->result : json_encode($row->result ?? null);
            $this->info('Visit reminders queued: ' . $queued);
            return 0;
        } catch (\Throwable $e) {
            $this->error('Error queueing visit reminders: ' . $e->getMessage());
            return 1;
        }
    }
}
