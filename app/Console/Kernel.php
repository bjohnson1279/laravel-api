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
        \App\Domains\Dispatch\Commands\ProcessLowStockInventory::class,
        \App\Domains\Billing\Commands\AutoChargeRecurringContracts::class,
        \App\Domains\Sales\Commands\ProcessAutomatedFollowups::class,
    ];

    protected function schedule(Schedule $schedule)
    {
        $schedule->command('notifications:process')->everyMinute();
        $schedule->command('notifications:pre-visit')->everyFifteenMinutes();
        $schedule->command('health-scores:calculate')->daily();
        $schedule->command('jobs:generate')->daily();
        $schedule->command('billing:auto-charge')->dailyAt('01:00');
        $schedule->command('inventory:check-low-stock')->dailyAt('06:00');
        $schedule->command('marketing:process-followups')->dailyAt('09:00');
    }

    protected function commands()
    {
        // $this->load(__DIR__.'/Commands');
    }
}
