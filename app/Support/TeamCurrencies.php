<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Team;
use Carbon\CarbonInterface;

/** Totals are never added across currencies: the dashboard and reports show one at a time. */
class TeamCurrencies
{
    /**
     * The one asked for, else the business's own, else one used in the period.
     *
     * @return array{0: string, 1: list<string>} the currency to show, and every one invoiced or paid in the period
     */
    public static function pick(Team $team, mixed $wanted, CarbonInterface $from, CarbonInterface $to): array
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $used = Invoice::where('team_id', $team->id)->where('status', '!=', 'draft')
            ->where(fn ($q) => $q->whereBetween('date', $range)->orWhereHas('payments', fn ($q) => $q->whereBetween('paid_at', $range)))
            ->distinct()->orderBy('currency')->pluck('currency')->all();
        $default = $team->default_currency ?: 'CAD';

        return [match (true) {
            in_array($wanted, $used, true) => $wanted,
            $used === [] || in_array($default, $used, true) => $default,
            default => $used[0],
        }, $used];
    }
}
