<?php

namespace App\Http\Controllers;

use App\Support\BackgroundHealth;

/**
 * /up/background for an uptime monitor (#161): 200 when the scheduler and the queue are running, 503 when not.
 * Plain text, one line per check, and nothing about anyone's account.
 */
class BackgroundHealthController extends Controller
{
    public function __invoke()
    {
        $checks = BackgroundHealth::checks();
        $ok = collect($checks)->every(fn ($c) => $c['ok']);
        $body = collect($checks)->map(fn ($c, $name) => ($c['ok'] ? 'ok' : 'FAIL')."  {$name}: {$c['detail']}")->implode("\n");

        return response($body."\n", $ok ? 200 : 503, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
