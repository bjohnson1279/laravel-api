<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        \App\Console\Commands\ProcessNotificationQueue::class,
        \App\Console\Commands\CalculateHealthScores::class,
        \App\Console\Commands\GenerateRecurringJobs::class,
    ];

    protected function schedule(Schedule $schedule)
    {
        $schedule->command('notifications:process')->everyMinute();
        $schedule->command('health-scores:calculate')->daily();
        $schedule->command('jobs:generate')->daily();
    }

    protected function commands()
    {
        // $this->load(__DIR__.'/Commands');
    }
}
