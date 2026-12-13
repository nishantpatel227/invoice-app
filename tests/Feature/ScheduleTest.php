<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

// Scheduled commands run without anyone to answer a prompt

it('cleans the activity log weekly without asking for confirmation in production', function () {
    $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains($e->command ?? '', 'activitylog:clean'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->command)->toContain('--force')
        ->and($events->first()->expression)->toBe('0 0 * * 0');

    // What the server does: production, nobody at the keyboard
    app()->detectEnvironment(fn () => 'production');
    expect(Artisan::call('activitylog:clean', ['--force' => true, '--no-interaction' => true]))->toBe(0);
});
