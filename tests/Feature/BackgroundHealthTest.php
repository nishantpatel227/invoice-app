<?php

use App\Support\BackgroundHealth;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

// The scheduler and queue run on their own; /up/background tells an uptime monitor when they stop (#161)

it('is healthy when the scheduler beat recently and nothing waits', function () {
    BackgroundHealth::beat();
    config(['queue.default' => 'database']);

    $this->get('/up/background')->assertOk()->assertSee('ok  scheduler')->assertSee('nothing waiting');
});

it('fails when the scheduler never ran or stopped', function () {
    $this->get('/up/background')->assertStatus(503)->assertSee('FAIL  scheduler: has never run');

    BackgroundHealth::beat();
    $this->travel(4)->minutes();
    $this->get('/up/background')->assertStatus(503)->assertSee('FAIL  scheduler: last ran 240s ago');
});

it('fails when an email has waited more than ten minutes, or a job failed in the last hour', function () {
    BackgroundHealth::beat();
    config(['queue.default' => 'database']);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(11)->timestamp, 'created_at' => now()->subMinutes(11)->timestamp]);
    $this->get('/up/background')->assertStatus(503)->assertSee('FAIL  queue: oldest job waiting');

    DB::table('jobs')->delete();
    DB::table('failed_jobs')->insert(['uuid' => 'x', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'boom', 'failed_at' => now()]);
    $this->get('/up/background')->assertStatus(503)->assertSee('FAIL  failed jobs: 1 failed in the last hour');
});

it('beats every minute, and runs a short queue worker only when asked', function () {
    $events = fn () => collect(app(Schedule::class)->events());
    expect($events()->contains(fn ($e) => $e->description === 'heartbeat' && $e->expression === '* * * * *'))->toBeTrue()
        ->and($events()->contains(fn ($e) => str_contains($e->command ?? '', 'queue:work')))->toBeFalse();
});
