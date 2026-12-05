<?php

use App\Models\RecurringProfile;
use Carbon\CarbonImmutable;

it('works out the next run', function (string $frequency, string $from, string $next) {
    $profile = new RecurringProfile(['frequency' => $frequency]);

    expect($profile->nextDateAfter(CarbonImmutable::parse($from))->toDateString())->toBe($next);
})->with([
    'weekly' => ['week', '2026-12-28', '2027-01-04'],
    'monthly' => ['month', '2026-03-15', '2026-04-15'],
    'month-end stays in February' => ['month', '2027-01-31', '2027-02-28'],
    'quarterly from a month-end' => ['quarter', '2026-11-30', '2027-02-28'],
    'yearly from a leap day' => ['year', '2028-02-29', '2029-02-28'],
]);
