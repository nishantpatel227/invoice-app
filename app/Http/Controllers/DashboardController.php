<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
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
        $saved = (array) $user->preference('dashboard', []);
        $period = in_array($saved['period'] ?? null, self::PERIODS, true) ? $saved['period'] : 'q';
        [$start, $end] = $this->range($period, $saved['from'] ?? null, $saved['to'] ?? null);
        [$prevStart, $prevEnd] = $this->previousRange($start, $end);

        $inRange = fn (CarbonImmutable $from, CarbonImmutable $to) => $user->invoices()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()]);

        $current = $inRange($start, $end)->get(['id', 'client_id', 'status', 'total', 'date', 'due_date']);
        $previous = $inRange($prevStart, $prevEnd)->get(['status', 'total']);
        $overdue = $user->invoices()->overdue();

        return Inertia::render('Dashboard', [
            'period' => $period,
            'range' => [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                'label' => $start->isSameYear($end)
                    ? $start->format('M j').' – '.$end->format('M j, Y')
                    : $start->format('M j, Y').' – '.$end->format('M j, Y'),
            ],
            'hasInvoices' => $user->invoices()->exists(),
            'hasClients' => $user->clients()->exists(),
            'hasBusinessName' => filled($user->name),
            'kpis' => [
                'collected' => $this->kpi($current, $previous, fn ($i) => $i->status === 'paid'),
                'outstanding' => $this->kpi($current, $previous, fn ($i) => $i->status === 'sent'),
                'overdue' => ['value' => (float) (clone $overdue)->sum('total'), 'count' => (clone $overdue)->count()],
                'issued' => [
                    'value' => $current->where('status', '!=', 'draft')->count(),
                    'previous' => $previous->where('status', '!=', 'draft')->count(),
                ],
            ],
            'attention' => $this->attention($user),
            'recent' => $user->invoices()->with('client:id,name')->latest()->latest('id')->take(6)
                ->get(['id', 'client_id', 'invoice_number', 'status', 'total', 'currency', 'date', 'due_date']),
            // Loaded after the first paint; the page shows skeletons meanwhile
            'chart' => Inertia::defer(fn () => $this->chart($current, $start, $end), 'insights'),
            'topClients' => Inertia::defer(fn () => $this->topClients($current), 'insights'),
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(string $period, ?string $from, ?string $to): array
    {
        $today = CarbonImmutable::today();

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

    private function kpi(Collection $current, Collection $previous, callable $filter): array
    {
        return [
            'value' => round((float) $current->filter($filter)->sum('total'), 2),
            'previous' => round((float) $previous->filter($filter)->sum('total'), 2),
        ];
    }

    /** Collected vs outstanding per bucket: weeks for short ranges, months otherwise. */
    private function chart(Collection $invoices, CarbonImmutable $start, CarbonImmutable $end): array
    {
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
            ];
        }

        foreach ($invoices as $invoice) {
            if (! in_array($invoice->status, ['paid', 'sent'], true)) {
                continue;
            }
            foreach ($buckets as &$bucket) {
                if ($invoice->date->between($bucket['from'], $bucket['to'])) {
                    $bucket[$invoice->status === 'paid' ? 'collected' : 'outstanding'] += $invoice->total;
                    break;
                }
            }
            unset($bucket);
        }

        return array_map(fn ($b) => [
            'label' => $b['label'],
            'collected' => round($b['collected'], 2),
            'outstanding' => round($b['outstanding'], 2),
        ], $buckets);
    }

    private function topClients(Collection $invoices): array
    {
        $paid = $invoices->where('status', 'paid')->whereNotNull('client_id')->groupBy('client_id')
            ->map(fn ($group) => round((float) $group->sum('total'), 2))
            ->sortDesc()->take(5);

        $names = auth()->user()->clients()->whereIn('id', $paid->keys())->pluck('name', 'id');

        return $paid->map(fn ($total, $id) => ['id' => $id, 'name' => $names[$id] ?? 'Client', 'total' => $total])
            ->values()->all();
    }

    /** Overdue first, then due within a week, then drafts. */
    private function attention($user): array
    {
        $today = CarbonImmutable::today();
        $columns = ['id', 'client_id', 'invoice_number', 'status', 'total', 'currency', 'date', 'due_date', 'created_at'];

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

        $drafts = $user->invoices()->where('status', 'draft')->with('client:id,name')->latest()->latest('id')->take(6)->get($columns)
            ->map(fn (Invoice $i) => $this->attentionRow($i, 'draft', 'Draft · not sent', 'send'));

        return $overdue->concat($soon)->concat($drafts)->take(6)->values()->all();
    }

    private function attentionRow(Invoice $invoice, string $tone, string $label, string $action): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->invoice_number,
            'client' => $invoice->client?->name ?? 'No client',
            'total' => $invoice->total,
            'currency' => $invoice->currency,
            'tone' => $tone,
            'label' => $label,
            'action' => $action,
        ];
    }
}
