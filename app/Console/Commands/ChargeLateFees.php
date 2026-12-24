<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\LateFees;
use App\Support\BusinessDay;
use Illuminate\Console\Command;

/**
 * Adds the late fee for teams that turned on automatic fees, once per invoice. Runs before the reminders, so they
 * ask for the new amount. Never reaches back: an invoice already that late when fees were turned on, or one more than
 * a week past the day (the team was off the paid plan), is left for the owner to decide.
 */
class ChargeLateFees extends Command
{
    private const CATCH_UP_DAYS = 7;

    protected $signature = 'invoices:charge-late-fees';

    protected $description = 'Add late fees to overdue invoices';

    public function handle(LateFees $fees): int
    {
        $charged = 0;

        Invoice::query()->overdue()->whereNull('late_fee_at')
            ->whereHas('team', fn ($q) => $q->where('late_fee_auto', true)->where('late_fee', '>', 0)->withPaidFeatures())
            ->with('team')
            ->chunkById(100, function ($invoices) use ($fees, &$charged) {
                foreach ($invoices as $invoice) {
                    $on = $invoice->due_date->copy()->addDays($invoice->team->late_fee_days);
                    $today = BusinessDay::today();
                    if ($on->gt($today) || $on->lt($today->subDays(self::CATCH_UP_DAYS)) || ($invoice->team->late_fee_since && $on->lt($invoice->team->late_fee_since))) {
                        continue;
                    }
                    if ($fees->charge($invoice, LateFees::suggested($invoice))) {
                        $this->line("{$invoice->invoice_number} ({$invoice->team->name})");
                        $charged++;
                    }
                }
            });

        $this->info("{$charged} late ".str('fee')->plural($charged).' added.');

        return self::SUCCESS;
    }
}
