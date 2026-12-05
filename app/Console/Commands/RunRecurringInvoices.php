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

        RecurringProfile::where('is_active', true)->whereDate('next_run_on', '<=', today())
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
