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
Schedule::command('activitylog:clean')->weekly();
