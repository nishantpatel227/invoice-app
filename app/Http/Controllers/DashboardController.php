<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Support\BusinessDay;
use App\Support\TeamCurrencies;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;

class DashboardController extends Controller
{
    private const PERIODS = ['month', 'q', 'year', 'custom'];

    public function index(Request $request)
    {
        $user = $request->user();

        // The range sticks between visits
        if (in_array($request->query('period'), self::PERIODS, true)) {
            $user->rememberPreference('dashboard', array_filter($request->only('period', 'from', 'to'), 'is_string'));
        }
        if (is_string($request->query('currency'))) {
            $user->rememberPreference("dashboard_currency.{$user->current_team_id}", $request->query('currency'));
        }
        $saved = (array) $user->preference('dashboard', []);
        $period = in_array($saved['period'] ?? null, self::PERIODS, true) ? $saved['period'] : 'q';
        [$start, $end] = $this->range($period, $saved['from'] ?? null, $saved['to'] ?? null);
        [$prevStart, $prevEnd] = $this->previousRange($start, $end);
        [$currency, $currencies] = TeamCurrencies::pick($user->currentTeam, $user->preference("dashboard_currency.{$user->current_team_id}"), $start, $end);

        $inRange = fn (CarbonImmutable $from, CarbonImmutable $to) => $user->invoices()->where('currency', $currency)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()]);

        $current = $inRange($start, $end)->get(['id', 'client_id', 'status', 'total', 'amount_paid', 'date', 'due_date', 'viewed_at']);
        $previous = $inRange($prevStart, $prevEnd)->get(['id', 'status', 'total', 'amount_paid', 'due_date', 'viewed_at']);
        // Collected = money received in the range, whenever the invoice was issued (partial payments count)
        $paidIn = fn (CarbonImmutable $from, CarbonImmutable $to) => Payment::where('team_id', $user->current_team_id)
            ->whereHas('invoice', fn ($q) => $q->whereNull('deleted_at')->where('currency', $currency))
            ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()]);
        $payments = $paidIn($start, $end)->with('invoice:id,client_id')->get(['id', 'invoice_id', 'amount', 'paid_at']);
        $overdue = $user->invoices()->overdue()->where('currency', $currency)->get(['id', 'total', 'amount_paid']);
        $owed = (float) $user->invoices()->where('status', 'sent')->where('currency', $currency)->get(['id', 'total', 'amount_paid'])->sum('balance');
        $sent = $current->where('status', 'sent');
        $late = fn (Invoice $i) => $i->due_date && $i->due_date->lt(BusinessDay::today());

        return Inertia::render('Dashboard', [
            'period' => $period,
            'currency' => $currency,
            'currencies' => $currencies,
            'range' => [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                'label' => $start->isSameYear($end)
                    ? $start->format('M j').' – '.$end->format('M j, Y')
                    : $start->format('M j, Y').' – '.$end->format('M j, Y'),
            ],
            'hasInvoices' => $user->invoices()->exists(),
            'hasClients' => $user->clients()->exists(),
            // Step 1 is done once the business is set up (or the person can't change it)
            'hasBusinessName' => (bool) $user->currentTeam?->setup_completed_at || ! $user->can('manage', $user->currentTeam),
            'kpis' => [
                'collected' => ['value' => round((float) $payments->sum('amount'), 2), 'previous' => round((float) $paidIn($prevStart, $prevEnd)->sum('amount'), 2)],
                'outstanding' => [
                    'value' => round((float) $current->where('status', 'sent')->sum('balance'), 2),
                    'previous' => round((float) $previous->where('status', 'sent')->sum('balance'), 2),
                ],
                'overdue' => ['value' => round((float) $overdue->sum('balance'), 2), 'count' => $overdue->count(),
                    // How much of everything owed now is late, in %
                    'share' => $owed > 0 ? (int) round($overdue->sum('balance') / $owed * 100) : 0],
                'issued' => [
                    'value' => $current->where('status', '!=', 'draft')->count(),
                    'previous' => $previous->where('status', '!=', 'draft')->count(),
                ],
            ],
            // What was invoiced in the period, by where the money is now
            'invoiced' => [
                'paid' => round($current->where('status', '!=', 'draft')->sum(fn (Invoice $i) => $i->total - $i->balance), 2),
                'due' => round($sent->reject($late)->sum('balance'), 2),
                'overdue' => round($sent->filter($late)->sum('balance'), 2),
            ],
            'attention' => $attention = $this->attention($user, $drafts = $user->invoices()->where('status', 'draft')->count()),
            'drafts' => $drafts,
            // Not the ones already under Needs attention, so no invoice shows twice
            'recent' => $user->invoices()->whereNotIn('id', array_column($attention, 'id'))->with('client:id,name')->latest()->latest('id')->take(7)
                ->get(['id', 'client_id', 'to_name', 'invoice_number', 'status', 'total', 'amount_paid', 'currency', 'date', 'due_date', 'viewed_at']),
            // Loaded after the first paint; the page shows skeletons meanwhile
            'chart' => Inertia::defer(fn () => $this->chart($current, $payments, $start, $end), 'insights'),
            'topClients' => Inertia::defer(fn () => $this->topClients($payments), 'insights'),
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(string $period, ?string $from, ?string $to): array
    {
        $today = BusinessDay::today();

        if ($period === 'custom' && $from && $to) {
            try {
                $start = CarbonImmutable::parse($from)->startOfDay();
                $end = CarbonImmutable::parse($to)->startOfDay();

                return $start->lte($end) ? [$start, $end] : [$end, $start];
            } catch (\Throwable) {
                // Fall through to the default range
            }
        }

        return match ($period) {
            'month' => [$today->startOfMonth(), $today->endOfMonth()->startOfDay()],
            'year' => [$today->startOfYear(), $today->endOfYear()->startOfDay()],
            default => [$today->subMonths(2)->startOfMonth(), $today->endOfMonth()->startOfDay()],
        };
    }

    /** The same number of days, immediately before. */
    private function previousRange(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $days = $start->diffInDays($end) + 1;

        return [$start->subDays($days), $start->subDay()];
    }

    /** Collected (by payment date) vs still owed (by issue date) per bucket: weeks for short ranges, months otherwise. */
    private function chart(Collection $invoices, Collection $payments, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $today = BusinessDay::today();
        $weekly = $start->diffInDays($end) <= 62;
        $buckets = [];

        foreach (CarbonPeriod::create($start, $weekly ? '1 week' : '1 month', $end) as $date) {
            $from = CarbonImmutable::instance($date);
            $from = $weekly ? $from : $from->startOfMonth();
            $buckets[] = [
                'key' => $from->toDateString(),
                'label' => $weekly ? $from->format('M j') : $from->format($start->isSameYear($end) ? 'M' : 'M y'),
                'from' => $from,
                'to' => $weekly ? $from->addDays(6) : $from->endOfMonth(),
                'collected' => 0.0,
                'outstanding' => 0.0,
                'issued' => 0,
            ];
        }

        $add = function (string $key, $date, float $amount) use (&$buckets) {
            foreach ($buckets as &$bucket) {
                if ($date->between($bucket['from'], $bucket['to'])) {
                    $bucket[$key] += $amount;
                    break;
                }
            }
            unset($bucket);
        };

        foreach ($payments as $payment) {
            $add('collected', $payment->paid_at, $payment->amount);
        }
        foreach ($invoices->where('status', 'sent') as $invoice) {
            $add('outstanding', $invoice->date, $invoice->balance);
        }

        foreach ($invoices->where('status', '!=', 'draft') as $invoice) {
            $add('issued', $invoice->date, 1);
        }

        return array_map(fn ($b) => [
            'label' => $b['label'],
            'from' => $b['from']->max($start)->toDateString(),
            'to' => $b['to']->min($end)->toDateString(),
            'issued' => (int) $b['issued'],
            'collected' => round($b['collected'], 2),
            'outstanding' => round($b['outstanding'], 2),
            // Still to come, so the chart's lines stop today; an invoice dated ahead still shows
            'upcoming' => $b['from']->gt($today) && ! $b['collected'] && ! $b['outstanding'],
        ], $buckets);
    }

    /** Who paid the most in the range, then everyone else as one row, so the rows add up to what was collected. */
    private function topClients(Collection $payments): array
    {
        $paid = $payments->filter(fn ($p) => $p->invoice?->client_id)->groupBy(fn ($p) => $p->invoice->client_id)
            ->map(fn ($group) => round((float) $group->sum('amount'), 2))
            ->sortDesc()->take(5);

        $names = auth()->user()->clients()->whereIn('id', $paid->keys())->pluck('name', 'id');

        $rows = $paid->map(fn ($total, $id) => ['id' => $id, 'name' => $names[$id] ?? 'Client', 'total' => $total])->values()->all();
        $other = round((float) $payments->sum('amount') - (float) $paid->sum(), 2);

        return $other > 0 ? [...$rows, ['id' => null, 'name' => 'Other', 'total' => $other]] : $rows;
    }

    /** Overdue, then due soon. A single draft gets its own row; more are one row on the page. */
    private function attention($user, int $drafts): array
    {
        $today = BusinessDay::today();
        $columns = ['id', 'client_id', 'to_name', 'invoice_number', 'status', 'total', 'amount_paid', 'currency', 'date', 'due_date', 'viewed_at', 'created_at'];

        $overdue = $user->invoices()->overdue()->with('client:id,name')->orderBy('due_date')->take(6)->get($columns)
            ->map(function (Invoice $i) use ($today) {
                $days = (int) $i->due_date->diffInDays($today);

                return $this->attentionRow($i, 'overdue', 'Overdue '.$days.' '.str('day')->plural($days), 'remind');
            });

        $soon = $user->invoices()->where('status', 'sent')
            ->whereBetween('due_date', [$today->toDateString(), $today->addDays(7)->toDateString()])
            ->with('client:id,name')->orderBy('due_date')->take(6)->get($columns)
            ->map(function (Invoice $i) use ($today) {
                $days = (int) $today->diffInDays($i->due_date);

                return $this->attentionRow($i, 'sent', $days === 0 ? 'Due today' : 'Due in '.$days.' '.str('day')->plural($days), 'view');
            });

        $draft = $drafts !== 1 ? collect() : $user->invoices()->where('status', 'draft')->with('client:id,name')->get($columns)
            ->map(fn (Invoice $i) => $this->attentionRow($i, 'draft', 'Not sent', 'send'));

        return $overdue->concat($soon)->take(6)->concat($draft)->values()->all();
    }

    private function attentionRow(Invoice $invoice, string $tone, string $label, string $action): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->invoice_number,
            'client' => $invoice->billToName() ?: 'No client',
            'total' => $invoice->status === 'sent' ? $invoice->balance : $invoice->total,
            'currency' => $invoice->currency,
            'tone' => $tone,
            'label' => $label,
            'action' => $action,
        ];
    }
}
