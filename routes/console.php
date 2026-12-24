<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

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
Schedule::command('plans:send-trial-emails')->dailyAt('10:00')->withoutOverlapping();
