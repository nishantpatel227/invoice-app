<?php

use App\Support\BackgroundHealth;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A heartbeat each minute, so /up/background and launch:check can tell cron is running (#161)
Schedule::call(fn () => BackgroundHealth::beat())->everyMinute()->name('heartbeat');

// Shared hosting (Hostinger) has no long-running worker: the scheduler starts a short one each minute instead (#161).
// Leave off where Supervisor or similar keeps `queue:work` running.
if (config('queue.schedule_worker')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5)->runInBackground();
}

// A gzipped copy of the database each night, kept 14 days (#162). Before model:prune, so it still has yesterday's trash
Schedule::command('db:backup')->dailyAt('02:30')->withoutOverlapping();

// Once a week, a locked copy in the owner's Google Drive. Nightly, so a failed week is tried again the next day
Schedule::command('backup:drive')->dailyAt('02:45')->withoutOverlapping();

// Empty the trash after 30 days and drop old sign-in history (see each model's prunable())
Schedule::command('model:prune')->daily()->at('03:00');

// Team history older than a year (config/activitylog.php)
Schedule::command('activitylog:clean --force')->weekly(); // --force: it asks for confirmation in production

// Recurring invoices due today, then late fees, then reminders (so they ask for the new amount). 14:00 UTC is the morning, and the same date, across Canada
Schedule::command('expenses:run-recurring')->dailyAt('14:05')->withoutOverlapping();
Schedule::command('invoices:run-recurring')->dailyAt('14:00')->withoutOverlapping();
Schedule::command('invoices:charge-late-fees')->dailyAt('14:20')->withoutOverlapping();
Schedule::command('invoices:send-reminders')->dailyAt('14:30')->withoutOverlapping();

// Trial ends in 3 days / trial ended emails to team owners
Schedule::command('plans:end-free-pro')->hourly()->withoutOverlapping();
Schedule::command('plans:send-trial-emails')->dailyAt('10:00')->withoutOverlapping();
