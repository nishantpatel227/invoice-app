<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Anonymous daily totals, such as how many guest PDFs were downloaded.
 * Stores only the day, a metric name and a number.
 */
class DailyCount
{
    public const GUEST_PDF = 'guest_pdf';

    /** New accounts whose first invoices were saved from the free generator. */
    public const GUEST_SIGNUP = 'guest_signup';

    public static function increment(string $metric): void
    {
        $day = today()->toDateString();

        DB::table('daily_counts')->insertOrIgnore(['day' => $day, 'metric' => $metric, 'count' => 0]);
        DB::table('daily_counts')->where(['day' => $day, 'metric' => $metric])->increment('count');
    }

    /**
     * Totals per day for the last $days days (today included), oldest first.
     *
     * @return Collection<string, array<int>> day => [metric => count]
     */
    public static function recent(int $days = 14): Collection
    {
        $from = today()->subDays($days - 1);
        $rows = DB::table('daily_counts')->where('day', '>=', $from->toDateString())->get();

        return collect(range(0, $days - 1))
            ->mapWithKeys(fn (int $i) => [$from->copy()->addDays($i)->toDateString() => []])
            ->map(fn (array $_, string $day) => $rows
                ->filter(fn ($row) => Carbon::parse($row->day)->toDateString() === $day)
                ->mapWithKeys(fn ($row) => [$row->metric => (int) $row->count])
                ->all());
    }
}
