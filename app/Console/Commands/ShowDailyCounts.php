<?php

namespace App\Console\Commands;

use App\Support\DailyCount;
use Illuminate\Console\Command;

class ShowDailyCounts extends Command
{
    protected $signature = 'stats:daily {--days=14 : How many days to show}';

    protected $description = 'Show daily totals for the free invoice tool (guest PDFs and sign-ups from guest invoices)';

    public function handle(): int
    {
        $days = max(1, min(365, (int) $this->option('days')));
        $counts = DailyCount::recent($days);

        $this->table(
            ['Day', 'Guest PDFs', 'Sign-ups from guest invoices'],
            $counts->map(fn (array $metrics, string $day) => [
                $day,
                $metrics[DailyCount::GUEST_PDF] ?? 0,
                $metrics[DailyCount::GUEST_SIGNUP] ?? 0,
            ])->values(),
        );
        $this->line('Total guest PDFs: '.$counts->sum(fn (array $metrics) => $metrics[DailyCount::GUEST_PDF] ?? 0));
        $this->line('Total sign-ups from guest invoices: '.$counts->sum(fn (array $metrics) => $metrics[DailyCount::GUEST_SIGNUP] ?? 0));

        return self::SUCCESS;
    }
}
