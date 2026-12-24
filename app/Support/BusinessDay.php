<?php

namespace App\Support;

use App\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;

/**
 * "Today" where the business is, for due dates, new documents and reports. Timestamps stay in UTC.
 * Set per request (HandleInertiaRequests, PortalController); Context carries it into queued emails and PDFs.
 * Scheduled commands leave it at UTC: they run at an hour when the date is the same across Canada.
 */
class BusinessDay
{
    public static function use(?Team $team): void
    {
        Context::addHidden('timezone', $team?->localTimeZone());
    }

    public static function zone(): string
    {
        return Context::getHidden('timezone') ?? config('app.timezone');
    }

    /** Midnight in the app's timezone, like the date columns, so the two compare day by day. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(self::zone())->toDateString());
    }
}
