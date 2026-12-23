<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Models\Expense;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunRecurringExpenses extends Command
{
    protected $signature = 'expenses:run-recurring';

    protected $description = 'Record due expenses without charging cards or copying receipts';

    public function handle(): int
    {
        $count = 0;
        $failed = false;
        foreach (Expense::where('next_run_on', '<', today()->addDay()->toDateString())->lazyById(100) as $row) {
            try {
                $count += DB::transaction(function () use ($row): int {
                    $source = Expense::lockForUpdate()->find($row->id);
                    if (! $source?->frequency || ! $source->next_run_on) {
                        return 0;
                    }
                    if (! $source->team->canUse(Feature::Expenses)
                        || ($source->billable && (! $source->client || $source->client->trashed()))) {
                        // Paused, not removed: saving the expense again resumes it from the next date
                        $source->forceFill(['next_run_on' => null])->save();
                        activity('expense')->performedOn($source)->tap(fn ($a) => $a->team_id = $source->team_id)
                            ->withProperties(['actor' => config('app.name')])
                            ->log("paused the repeating {$source->vendor} expense");

                        return 0;
                    }

                    $made = 0;
                    $due = $source->next_run_on;
                    while ($due->lte(today()) && $made < 12) {
                        // The original date remains the anchor. A shortened February never shifts March.
                        Expense::withTrashed()->firstOrCreate([
                            'source_expense_id' => $source->id, 'occurrence_on' => $due->toDateString(),
                        ], [
                            ...$source->only(['team_id', 'user_id', 'vendor', 'category', 'amount', 'tax_amount',
                                'currency', 'description', 'billable', 'client_id']),
                            'date' => $due->toDateString(),
                        ]);
                        $due = $source->nextOccurrence($due);
                        $made++;
                    }
                    $source->forceFill(['next_run_on' => $due])->save();

                    return $made;
                }, 3);
            } catch (\Throwable $e) {
                report($e);
                $this->error("Could not process expense {$row->id}.");
                $failed = true;
            }
        }
        $this->info("{$count} expense occurrences processed.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
