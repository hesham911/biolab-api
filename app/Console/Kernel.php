<?php

namespace App\Console;

use App\Jobs\RemindPendingSignatureJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Run signature reminders daily at 9 AM
        $schedule->call(function () {
            $job = new RemindPendingSignatureJob;
            $job->handle(app(\App\Services\V1\Auth\Otp\WhatsappSender::class));
        })
            ->dailyAt('09:00')
            ->withoutOverlapping();

        $schedule->command('serials:send-warranty-reminders')
            ->dailyAt('09:00')
            ->withoutOverlapping();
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
