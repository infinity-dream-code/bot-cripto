<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $timezone = config('crypto.timezone', 'Asia/Jakarta');

        $schedule->command('crypto:collect-prices')
            ->everyFiveMinutes()
            ->timezone($timezone)
            ->withoutOverlapping(4);

        $schedule->command('crypto:send-price-report')
            ->cron('0,40 0-22/2 * * *')
            ->timezone($timezone)
            ->withoutOverlapping(30);

        $schedule->command('crypto:send-price-report')
            ->cron('20 1-23/2 * * *')
            ->timezone($timezone)
            ->withoutOverlapping(30);
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
