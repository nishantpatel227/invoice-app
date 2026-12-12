<?php

namespace App\Console\Commands;

use App\Models\RecurringProfile;
use App\Services\RecurringRunner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Makes the invoices that recurring schedules have due today (and catches up on any missed days). */
class RunRecurringInvoices extends Command
{
    protected $signature = 'invoices:run-recurring';

    protected $description = 'Create invoices from recurring schedules that are due';

    public function handle(RecurringRunner $runner): int
    {
        $made = 0;

        // Recurring invoices are a paid feature. A free team's schedules that come due are paused rather than
        // left waiting, so upgrading later doesn't make a pile of back-dated invoices; the owner resumes them.
        RecurringProfile::where('is_active', true)->whereDate('next_run_on', '<=', today())
            ->whereDoesntHave('team', fn ($q) => $q->withPaidFeatures())
            ->with('team')
            ->each(function (RecurringProfile $profile) {
                $profile->update(['is_active' => false]);
                activity('team')->performedOn($profile->team)->tap(fn ($a) => $a->team_id = $profile->team_id)
                    ->withProperties(['actor' => config('app.name')])
                    ->log('paused the recurring schedule '.($profile->name ?: "#{$profile->id}").' (recurring invoices need the paid plan)');
                $this->line("Paused schedule {$profile->id} ({$profile->team->name}): free plan");
            });

        RecurringProfile::where('is_active', true)->whereDate('next_run_on', '<=', today())
            ->whereHas('team', fn ($q) => $q->withPaidFeatures())
            ->with(['team', 'client', 'user'])
            ->chunkById(50, function ($profiles) use ($runner, &$made) {
                foreach ($profiles as $profile) {
                    // At most 12 catch-up runs per profile, in case the scheduler was off for a long time
                    for ($n = 0; $n < 12 && $profile->is_active && CarbonImmutable::parse($profile->next_run_on)->lte(today()); $n++) {
                        $invoice = $runner->run($profile);
                        if (! $invoice) {
                            break;
                        }
                        $this->line("{$invoice->invoice_number} for {$profile->client->name}");
                        $made++;
                        $profile->refresh();
                    }
                }
            });

        $this->info("{$made} ".str('invoice')->plural($made).' created.');

        return self::SUCCESS;
    }
}
