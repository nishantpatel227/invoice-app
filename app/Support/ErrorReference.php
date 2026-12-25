<?php

namespace App\Support;

use App\Mail\ServerErrorAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;
use WeakMap;

/**
 * A short code for each server error (#160): written to the log with it, shown on the error page, and in the email
 * to ALERT_EMAIL, so "my invoice page broke" can be matched to the line in the log.
 */
class ErrorReference
{
    /** @var WeakMap<Throwable, string>|null */
    private static ?WeakMap $codes = null;

    /** The same code every time it's asked for the same error: the log, the page and the email agree */
    public static function for(Throwable $e): string
    {
        self::$codes ??= new WeakMap;

        // Letters and digits that can't be misread over the phone (no 0/O, 1/I/L)
        return self::$codes[$e] ??= substr(str_shuffle(str_repeat('ABCDEFGHJKMNPQRSTUVWXYZ23456789', 3)), 0, 8);
    }

    /**
     * Emails ALERT_EMAIL about a server error, at most once an hour for the same error (same class, file and line).
     * Sent straight away, not queued, so a stuck queue can't hide it. Never throws: reporting must not fail.
     */
    public static function alert(Throwable $e): void
    {
        $to = config('app.alert_email');
        if (! $to) {
            return;
        }

        try {
            if (! Cache::add('error-alert:'.md5($e::class.$e->getFile().$e->getLine()), true, now()->addHour())) {
                return;
            }

            $request = app()->runningInConsole() ? null : request();
            $lines = [
                'A server error happened on '.config('app.url').' ('.app()->environment().').',
                '',
                'Reference: '.self::for($e),
                'When: '.now()->toDateTimeString().' UTC',
                'Where: '.($request ? $request->method().' '.$request->path() : 'console: '.implode(' ', $_SERVER['argv'] ?? [])),
                'What: '.$e::class.': '.Str::limit($e->getMessage(), 500),
                'At: '.str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine(),
                '',
                'The full trace is in storage/logs under the same reference. More of the same error in the next hour stay in the log only.',
            ];

            Mail::to($to)->send(new ServerErrorAlert(self::for($e), $lines));
        } catch (Throwable $mailError) {
            Log::warning('Could not email the error alert: '.$mailError->getMessage());
        }
    }
}
