<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        \App\Domains\Comms\Commands\ProcessNotificationQueue::class,
        \App\Domains\Comms\Commands\GeneratePreVisitNotifications::class,
        \App\Domains\CRM\Commands\CalculateHealthScores::class,
        \App\Domains\Dispatch\Commands\GenerateRecurringJobs::class,
        \App\Domains\Billing\Commands\AutoChargeRecurringContracts::class,
    ];

    protected function schedule(Schedule $schedule)
    {
        $schedule->command('notifications:process')->everyMinute();
        $schedule->command('notifications:pre-visit')->everyFifteenMinutes();
        $schedule->command('health-scores:calculate')->daily();
        $schedule->command('jobs:generate')->daily();
    }

    protected function commands()
    {
        // $this->load(__DIR__.'/Commands');
    }
}
