<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\BusinessDay;
use App\Support\TeamCurrencies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Money over a date range: what was invoiced, collected and owed, tax collected (for GST/HST returns),
 * who owes what by age, and sales by client. Each one downloads as a CSV for the accountant.
 */
class ReportsController extends Controller
{
    private const REPORTS = ['invoices', 'payments', 'tax', 'aging', 'clients'];

    public function index(Request $request)
    {
        $team = $request->user()->currentTeam;
        [$from, $to, $preset] = $this->range($request);

        [$currency, $currencies] = TeamCurrencies::pick($team, $request->query('currency'), $from, $to);
        $invoices = $this->invoices($team->id, $from, $to)->where('currency', $currency)->get();
        $payments = $this->payments($team->id, $from, $to, $currency)->get();

        return Inertia::render('Reports/Index', [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'preset' => $preset],
            'currency' => $currency,
            'currencies' => $currencies,
            'summary' => [
                'invoiced' => round($invoices->sum('total'), 2),
                'invoiced_count' => $invoices->count(),
                'collected' => round($payments->sum('amount'), 2),
                'payments_count' => $payments->count(),
                'tax' => round($invoices->sum('tax_total'), 2),
                'outstanding' => round($this->openInvoices($team->id, $currency)->get()->sum('balance'), 2),
            ],
            'tax' => $this->taxSummary($invoices),
            'aging' => $this->aging($team->id, $currency),
            'clients' => $this->byClient($invoices, $payments, $currency)->take(10)->values(),
            'monthly' => $this->monthly($invoices, $payments, $from, $to),
            'taxNumber' => $team->tax_number,
        ]);
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        abort_unless(in_array($report, self::REPORTS, true), 404);
        $team = $request->user()->currentTeam;
        [$from, $to] = $this->range($request);
        // Invoices and payments list every currency in a column of their own; the summaries are for one
        [$currency, $currencies] = TeamCurrencies::pick($team, $request->query('currency'), $from, $to);
        $suffix = $report === 'aging' ? BusinessDay::today()->toDateString() : $from->toDateString().'_to_'.$to->toDateString();
        if (count($currencies) > 1 && ! in_array($report, ['invoices', 'payments'], true)) {
            $suffix = $currency.'_'.$suffix;
        }

        [$header, $rows] = match ($report) {
            'invoices' => [
                ['Number', 'Client', 'Issued', 'Due', 'Status', 'Currency', 'Subtotal', 'Discount', 'Shipping', 'Tax', 'Late fee', 'Total', 'Paid', 'Balance'],
                $this->invoices($team->id, $from, $to)->with('client:id,name')->orderBy('date')->get()->map(fn (Invoice $i) => [
                    $i->invoice_number, $i->billToName(), $i->date?->toDateString(), $i->due_date?->toDateString(), $i->display_status,
                    $i->currency, $i->subtotal, $i->discount_amount, $i->shipping, $i->tax_total, $i->late_fee, $i->total, $i->amount_paid, $i->balance,
                ]),
            ],
            'payments' => [
                ['Date', 'Invoice', 'Client', 'Method', 'Reference', 'Currency', 'Amount', 'Notes'],
                $this->payments($team->id, $from, $to)->with('invoice.client:id,name')->orderBy('paid_at')->get()->map(fn (Payment $p) => [
                    $p->paid_at->toDateString(), $p->invoice?->invoice_number, $p->invoice?->billToName(),
                    Payment::METHODS[$p->method] ?? $p->method, $p->reference, $p->invoice?->currency, $p->amount, $p->notes,
                ]),
            ],
            'tax' => [
                ['Tax', 'Rate %', 'Taxable sales', 'Tax collected'],
                collect($this->taxSummary($this->invoices($team->id, $from, $to)->where('currency', $currency)->get()))->map(fn ($t) => [$t['name'], $t['rate'], $t['taxable'], $t['amount']]),
            ],
            'aging' => [
                ['Client', 'Current', '1–30 days', '31–60 days', '61–90 days', 'Over 90 days', 'Total'],
                collect($this->aging($team->id, $currency)['clients'])->map(fn ($c) => [$c['name'], ...array_values($c['buckets']), $c['total']]),
            ],
            'clients' => [
                ['Client', 'Invoices', 'Invoiced', 'Collected', 'Owed now'],
                $this->byClient($this->invoices($team->id, $from, $to)->where('currency', $currency)->get(), $this->payments($team->id, $from, $to, $currency)->get(), $currency)
                    ->map(fn ($c) => [$c['name'], $c['count'], $c['invoiced'], $c['collected'], $c['outstanding']]),
            ],
        };

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads accents
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => $this->safeCell($v), $row));
            }
            fclose($out);
        }, "{$report}_{$suffix}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} */
    private function range(Request $request): array
    {
        $today = BusinessDay::today();
        $preset = (string) $request->query('preset', 'year');

        if ($preset === 'custom') {
            try {
                $from = CarbonImmutable::parse((string) $request->query('from'))->startOfDay();
                $to = CarbonImmutable::parse((string) $request->query('to'))->startOfDay();

                return $from->lte($to) ? [$from, $to, 'custom'] : [$to, $from, 'custom'];
            } catch (\Throwable) {
                $preset = 'year';
            }
        }

        $quarterStart = $today->firstOfQuarter();

        return match ($preset) {
            'month' => [$today->startOfMonth(), $today->endOfMonth()->startOfDay(), 'month'],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay(), 'last_month'],
            'quarter' => [$quarterStart, $quarterStart->lastOfQuarter(), 'quarter'],
            'last_quarter' => [$quarterStart->subMonths(3), $quarterStart->subDay(), 'last_quarter'],
            'last_year' => [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()->startOfDay(), 'last_year'],
            default => [$today->startOfYear(), $today->endOfYear()->startOfDay(), 'year'],
        };
    }

    /** Invoices issued in the range (not drafts). */
    private function invoices(int $teamId, CarbonImmutable $from, CarbonImmutable $to)
    {
        return Invoice::where('team_id', $teamId)->where('status', '!=', 'draft')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
    }

    private function payments(int $teamId, CarbonImmutable $from, CarbonImmutable $to, ?string $currency = null)
    {
        return Payment::where('team_id', $teamId)->whereHas('invoice', fn ($q) => $q->whereNull('deleted_at')->when($currency, fn ($q) => $q->where('currency', $currency)))
            ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()]);
    }

    private function openInvoices(int $teamId, string $currency)
    {
        return Invoice::where('team_id', $teamId)->where('status', 'sent')->where('currency', $currency);
    }

    /** Tax collected per tax (GST, HST 13%, PST BC…), with the sales it was charged on. */
    private function taxSummary(Collection $invoices): array
    {
        $rows = [];
        foreach ($invoices as $invoice) {
            foreach ((array) $invoice->tax_breakdown as $tax) {
                $key = ($tax['name'] ?? $tax['label'] ?? 'Tax').'|'.($tax['rate'] ?? 0);
                $rows[$key] ??= ['name' => $tax['name'] ?? $tax['label'] ?? 'Tax', 'rate' => (float) ($tax['rate'] ?? 0), 'taxable' => 0.0, 'amount' => 0.0];
                $rows[$key]['amount'] += (float) ($tax['amount'] ?? 0);
                $rows[$key]['taxable'] += ($tax['rate'] ?? 0) > 0 ? (float) ($tax['amount'] ?? 0) / ($tax['rate'] / 100) : 0;
            }
        }

        return collect($rows)->map(fn ($r) => [...$r, 'taxable' => round($r['taxable'], 2), 'amount' => round($r['amount'], 2)])
            ->sortBy('name')->values()->all();
    }

    /** What's owed today, by how late it is. */
    private function aging(int $teamId, string $currency): array
    {
        $buckets = ['current' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'over' => 0.0];
        $clients = [];
        $today = BusinessDay::today();

        foreach ($this->openInvoices($teamId, $currency)->with('client:id,name')->get() as $invoice) {
            $late = $invoice->due_date && $invoice->due_date->lt($today) ? (int) $invoice->due_date->diffInDays($today) : 0;
            $bucket = match (true) {
                $late === 0 => 'current', $late <= 30 => 'd30', $late <= 60 => 'd60', $late <= 90 => 'd90', default => 'over'
            };
            $buckets[$bucket] += $invoice->balance;

            $id = $this->clientKey($invoice);
            $clients[$id] ??= ['id' => $invoice->client_id, 'name' => $invoice->billToName() ?: 'No client', 'buckets' => array_fill_keys(array_keys($buckets), 0.0), 'total' => 0.0];
            $clients[$id]['buckets'][$bucket] += $invoice->balance;
            $clients[$id]['total'] += $invoice->balance;
        }

        return [
            'buckets' => array_map(fn ($v) => round($v, 2), $buckets),
            'clients' => collect($clients)->map(fn ($c) => [...$c, 'buckets' => array_map(fn ($v) => round($v, 2), $c['buckets']), 'total' => round($c['total'], 2)])
                ->sortByDesc('total')->values()->all(),
        ];
    }

    /**
     * @param  EloquentCollection<int, Invoice>  $invoices
     * @param  EloquentCollection<int, Payment>  $payments
     */
    private function byClient(EloquentCollection $invoices, EloquentCollection $payments, string $currency): Collection
    {
        $payments->loadMissing('invoice');
        $invoices->loadMissing('client:id,name');
        $teamId = (int) $invoices->first()?->team_id;
        $open = $this->openInvoices($teamId, $currency)->get()->groupBy($this->clientKey(...));
        $collected = $payments->groupBy(fn (Payment $p) => $p->invoice ? $this->clientKey($p->invoice) : '');

        return $invoices->groupBy($this->clientKey(...))->map(fn ($group, $key) => [
            'id' => $key,
            'name' => $group->first()->billToName() ?: 'No client',
            'count' => $group->count(),
            'invoiced' => round($group->sum('total'), 2),
            'collected' => round(($collected[$key] ?? collect())->sum('amount'), 2),
            'outstanding' => round(($open[$key] ?? collect())->sum('balance'), 2),
        ])->sortByDesc('invoiced')->values();
    }

    /** Invoices without a saved client are grouped by the name typed on them. */
    private function clientKey(Invoice $invoice): string
    {
        return (string) ($invoice->client_id ?? 'name:'.mb_strtolower(trim((string) $invoice->to_name)));
    }

    private function monthly(Collection $invoices, Collection $payments, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $months = [];
        for ($m = $from->startOfMonth(); $m->lte($to); $m = $m->addMonth()) {
            $months[$m->format('Y-m')] = ['label' => $m->format($from->isSameYear($to) ? 'M' : 'M y'), 'invoiced' => 0.0, 'collected' => 0.0];
            if (count($months) >= 36) {
                break;
            }
        }
        $thisMonth = BusinessDay::today()->format('Y-m');
        foreach ($invoices as $i) {
            if (isset($months[$k = $i->date->format('Y-m')])) {
                $months[$k]['invoiced'] += $i->total;
            }
        }
        foreach ($payments as $p) {
            if (isset($months[$k = $p->paid_at->format('Y-m')])) {
                $months[$k]['collected'] += $p->amount;
            }
        }

        return array_map(fn ($m, $key) => [
            'label' => $m['label'],
            'invoiced' => round($m['invoiced'], 2),
            'collected' => round($m['collected'], 2),
            // As on the dashboard: the chart's lines stop this month, unless something is dated ahead
            'upcoming' => $key > $thisMonth && ! $m['invoiced'] && ! $m['collected'],
        ], $months, array_keys($months));
    }

    /** Stops a spreadsheet treating "=…" from a client name as a formula. */
    private function safeCell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
