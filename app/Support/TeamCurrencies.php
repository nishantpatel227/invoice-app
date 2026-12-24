<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Team;

/** Totals are never added across currencies: the dashboard and reports show one at a time. */
class TeamCurrencies
{
    /**
     * The one asked for, else the business's own, else one it has invoices in.
     *
     * @return array{0: string, 1: list<string>} the currency to show, and every one it has sent invoices in
     */
    public static function pick(Team $team, mixed $wanted): array
    {
        $used = Invoice::where('team_id', $team->id)->where('status', '!=', 'draft')
            ->distinct()->orderBy('currency')->pluck('currency')->all();
        $default = $team->default_currency ?: 'CAD';

        return [match (true) {
            in_array($wanted, $used, true) => $wanted,
            $used === [] || in_array($default, $used, true) => $default,
            default => $used[0],
        }, $used];
    }
}
