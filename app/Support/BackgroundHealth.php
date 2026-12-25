<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Whether the work that runs without anyone watching is running (#161): the scheduler (recurring invoices, reminders,
 * late fees, trial emails) and the queue (every email). For /up/background and launch:check.
 */
class BackgroundHealth
{
    public const HEARTBEAT = 'heartbeat:scheduler';

    /** The scheduler beats every minute; three minutes without one means cron stopped */
    public const SCHEDULER_STALE_AFTER = 180;

    /** An email waiting longer than this means no worker is taking jobs */
    public const QUEUE_STALE_AFTER = 600;

    public static function beat(): void
    {
        Cache::forever(self::HEARTBEAT, now()->timestamp);
    }

    /** @return array<string, array{ok: bool, detail: string}> */
    public static function checks(): array
    {
        return ['scheduler' => self::scheduler(), 'queue' => self::queue(), 'failed jobs' => self::failedJobs()];
    }

    /** @return array{ok: bool, detail: string} */
    public static function scheduler(): array
    {
        $last = Cache::get(self::HEARTBEAT);
        if (! $last) {
            return ['ok' => false, 'detail' => 'has never run: add `* * * * * php artisan schedule:run` to cron'];
        }
        $ago = now()->timestamp - (int) $last;

        return ['ok' => $ago <= self::SCHEDULER_STALE_AFTER, 'detail' => "last ran {$ago}s ago"];
    }

    /** @return array{ok: bool, detail: string} */
    public static function queue(): array
    {
        if (config('queue.default') !== 'database') {
            return ['ok' => true, 'detail' => 'not the database queue ('.config('queue.default').'), not checked'];
        }

        try {
            $oldest = DB::connection(config('queue.connections.database.connection'))
                ->table(config('queue.connections.database.table', 'jobs'))
                ->whereNull('reserved_at')->min('available_at');
        } catch (Throwable) {
            return ['ok' => false, 'detail' => 'the jobs table can’t be read'];
        }
        if (! $oldest) {
            return ['ok' => true, 'detail' => 'nothing waiting'];
        }
        $wait = max(0, now()->timestamp - (int) $oldest);

        return ['ok' => $wait <= self::QUEUE_STALE_AFTER, 'detail' => "oldest job waiting {$wait}s"];
    }

    /** @return array{ok: bool, detail: string} */
    public static function failedJobs(): array
    {
        try {
            $count = DB::table(config('queue.failed.table', 'failed_jobs'))->where('failed_at', '>=', now()->subHour())->count();
        } catch (Throwable) {
            return ['ok' => true, 'detail' => 'no failed_jobs table, not checked'];
        }

        return ['ok' => $count === 0, 'detail' => $count ? "{$count} failed in the last hour: php artisan queue:failed" : 'none in the last hour'];
    }
}
