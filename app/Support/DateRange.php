<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** The date ranges people pick by name, the same on every page, in the business's own time zone. */
class DateRange
{
    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null null for a name that isn't one of these */
    public static function named(string $name): ?array
    {
        $today = BusinessDay::today();
        $quarter = $today->firstOfQuarter();
        $lastMonth = $today->subMonthNoOverflow();

        return match ($name) {
            'month' => [$today->startOfMonth(), $today->endOfMonth()->startOfDay()],
            'last_month' => [$lastMonth->startOfMonth(), $lastMonth->endOfMonth()->startOfDay()],
            'q' => [$today->startOfMonth()->subMonths(2), $today->endOfMonth()->startOfDay()],
            'quarter' => [$quarter, $quarter->lastOfQuarter()],
            'last_quarter' => [$quarter->subMonths(3), $quarter->subDay()],
            'year' => [$today->startOfYear(), $today->endOfYear()->startOfDay()],
            'last_year' => [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()->startOfDay()],
            default => null,
        };
    }

    /** A date typed or linked to, or null when it isn't one. */
    public static function day(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false
            ? CarbonImmutable::parse($value)->startOfDay()
            : null;
    }
}
