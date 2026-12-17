<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /** Registered by bootstrap/app.php (withCommands) as well as this kernel. */
    public const COMMANDS = [
        \App\Domains\Comms\Commands\ProcessNotificationQueue::class,
        \App\Domains\Comms\Commands\GeneratePreVisitNotifications::class,
        \App\Domains\CRM\Commands\CalculateHealthScores::class,
        \App\Domains\Dispatch\Commands\GenerateRecurringJobs::class,
        \App\Domains\Dispatch\Commands\ProcessLowStockInventory::class,
        \App\Domains\Billing\Commands\AutoChargeRecurringContracts::class,
        \App\Domains\Sales\Commands\ProcessAutomatedFollowups::class,
    ];

    protected $commands = self::COMMANDS;

    protected function schedule(Schedule $schedule)
    {
        static::defineSchedule($schedule);
    }

    /**
     * The schedule, shared with bootstrap/app.php (withSchedule). Same times as
     * the Express and FastAPI in-process schedulers. Run it with
     * `php artisan schedule:work` (the laravel-scheduler compose service).
     */
    public static function defineSchedule(Schedule $schedule): void
    {
        $schedule->command('notifications:process')->everyMinute()->withoutOverlapping();
        $schedule->command('notifications:pre-visit')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('health-scores:calculate')->daily()->withoutOverlapping();
        $schedule->command('jobs:generate')->daily()->withoutOverlapping();
        $schedule->command('billing:auto-charge')->dailyAt('01:00')->withoutOverlapping();
        $schedule->command('inventory:check-low-stock')->dailyAt('06:00')->withoutOverlapping();
        $schedule->command('marketing:process-followups')->dailyAt('09:00')->withoutOverlapping();
    }

    protected function commands()
    {
        // $this->load(__DIR__.'/Commands');
    }
}
