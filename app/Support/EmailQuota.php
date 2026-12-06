<?php

namespace App\Support;

use App\Models\Team;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * How many emails a team may send today: invoices, estimates, reminders and invitations, one per address.
 * Teams whose owner hasn't confirmed their email address get a much smaller allowance.
 */
class EmailQuota
{
    public static function limit(Team $team): int
    {
        return $team->owner?->hasVerifiedEmail()
            ? (int) config('limits.daily_emails')
            : (int) config('limits.unverified_daily_emails');
    }

    public static function used(Team $team): int
    {
        return (int) Cache::get(self::key($team), 0);
    }

    public static function remaining(Team $team): int
    {
        return max(0, self::limit($team) - self::used($team));
    }

    /** Counts the emails if there's room for all of them; false (and nothing counted) if not. */
    public static function take(Team $team, int $count = 1): bool
    {
        if (self::remaining($team) < $count) {
            return false;
        }

        $key = self::key($team);
        Cache::add($key, 0, now()->endOfDay()->addHour());
        Cache::increment($key, $count);

        return true;
    }

    /** For forms: count the emails, or show a message on the given field. */
    public static function takeOrFail(Team $team, int $count = 1, string $field = 'to'): void
    {
        if (! self::take($team, $count)) {
            throw ValidationException::withMessages([$field => self::message($team)]);
        }
    }

    public static function message(Team $team): string
    {
        $limit = self::limit($team);
        $message = "You’ve reached today’s limit of {$limit} emails. It resets at midnight.";

        return $team->owner?->hasVerifiedEmail()
            ? $message
            : $message.' Confirm your email address to send more.';
    }

    private static function key(Team $team): string
    {
        return 'email-quota:'.$team->id.':'.today()->toDateString();
    }
}
