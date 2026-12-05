<?php

namespace App\Http\Controllers;

use App\Http\Requests\InvoiceRequest;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Invoice;
use App\Support\ActivityPresenter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class InvoiceController extends Controller
{
    private const INVOICE_FIELDS = [
        'from_name', 'client_id', 'invoice_number', 'date', 'due_date', 'payment_terms', 'po_number',
        'subtotal', 'tax_percent', 'discount', 'shipping', 'total', 'notes', 'terms', 'status',
    ];

    private const ITEM_FIELDS = ['description', 'quantity', 'rate', 'amount'];

    private const SORTS = [
        'number' => 'invoice_number',
        'date' => 'date',
        'due' => 'due_date',
        'total' => 'total',
        'created' => 'created_at',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $saved = $this->rememberFilters($request, 'invoices', ['status', 'client', 'sort', 'dir']);
        $filters = [
            'q' => (string) $request->query('q', ''),
            'status' => (string) ($saved['status'] ?? 'all'),
            'client' => (int) ($saved['client'] ?? 0) ?: null,
            'sort' => array_key_exists($saved['sort'] ?? '', self::SORTS) ? $saved['sort'] : 'created',
            'dir' => ($saved['dir'] ?? null) === 'asc' ? 'asc' : 'desc',
        ];

        $invoices = $user->invoices()
            ->with('client:id,name,company_name')
            ->search($filters['q'])
            ->displayStatus($filters['status'])
            ->when($filters['client'], fn ($q, $id) => $q->where('client_id', $id))
            ->orderBy(self::SORTS[$filters['sort']], $filters['dir'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $base = fn () => $user->invoices()->search($filters['q'])
            ->when($filters['client'], fn ($q, $id) => $q->where('client_id', $id));

        return Inertia::render('Invoices/Index', [
            'invoices' => $invoices,
            'filters' => $filters,
            'counts' => collect(['all', 'draft', 'sent', 'overdue', 'paid'])
                ->mapWithKeys(fn ($s) => [$s => $base()->displayStatus($s)->count()]),
            'clients' => $user->clients()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Mark several invoices sent or paid, or delete them. */
    public function bulk(Request $request)
    {
        Gate::authorize('create', Invoice::class);

        $data = $request->validate([
            'action' => 'required|in:sent,paid,draft,delete',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        // One model at a time so each change lands in the history
        $invoices = $request->user()->invoices()->whereIn('id', $data['ids'])->get();
        $count = $invoices->count();

        if ($data['action'] === 'delete') {
            DB::transaction(fn () => $invoices->each->delete());
            $this->toast($count.' '.str('invoice')->plural($count).' moved to the trash.', 'success', $this->undoTrash('invoice', $invoices->modelKeys()));
        } else {
            DB::transaction(fn () => $invoices->each->update(['status' => $data['action']]));
            $this->toast($count.' '.str('invoice')->plural($count).' marked '.$data['action'].'.');
        }

        return back();
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Invoice::class);

        return Inertia::render('Invoices/Create', [
            'user' => $request->user()->only('id', 'name', 'email'),
            'nextInvoiceNumber' => Invoice::nextNumberFor($request->user()->current_team_id),
            'clients' => $this->clientsFor($request),
            'usedNumbers' => $request->user()->invoices()->withTrashed()->pluck('invoice_number'),
            'clientId' => $request->integer('client') ?: null,
        ]);
    }

    public function store(InvoiceRequest $request)
    {
        $data = $request->validated();

        $invoice = DB::transaction(function () use ($request, $data) {
            $invoice = $request->user()->invoices()->create([
                'user_id' => $request->user()->id,
                ...Arr::only($data, self::INVOICE_FIELDS),
                'from_name' => $data['from_name'] ?? '',
                'currency' => $this->currencyFor($data['client_id']),
            ]);

            foreach ($data['items'] as $item) {
                $invoice->items()->create(Arr::only($item, self::ITEM_FIELDS));
            }

            return $invoice;
        });

        $this->toast($invoice->status === 'sent' ? "{$invoice->invoice_number} saved and marked sent." : "{$invoice->invoice_number} saved.");

        return redirect()->route('invoices.show', $invoice);
    }

    public function show(Invoice $invoice)
    {
        Gate::authorize('view', $invoice);

        return Inertia::render('Invoices/Show', [
            'invoice' => $invoice->load(['items', 'client']),
            'history' => Inertia::defer(fn () => ActivityPresenter::many(
                Activity::forSubject($invoice)->with(['causer', 'subject'])->latest('id')->take(30)->get(),
                auth()->id(),
            )),
        ]);
    }

    public function edit(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);

        return Inertia::render('Invoices/Edit', [
            'invoice' => $invoice->load('items'),
            'clients' => $this->clientsFor($request),
            'user' => $request->user()->only('id', 'name', 'email'),
            'usedNumbers' => $request->user()->invoices()->withTrashed()->whereKeyNot($invoice->id)->pluck('invoice_number'),
        ]);
    }

    public function update(InvoiceRequest $request, Invoice $invoice)
    {
        $this->save($invoice, $request->validated());
        $this->toast("{$invoice->invoice_number} saved.");

        return redirect()->route('invoices.show', $invoice);
    }

    /** Autosave for drafts: same rules as update, answers with JSON instead of a redirect. */
    public function autosave(InvoiceRequest $request, Invoice $invoice)
    {
        abort_unless($invoice->status === 'draft', 409, 'Only drafts are autosaved.');

        // Autosaves don't each make a history entry: one "edited the draft" per person per 15 minutes
        activity()->withoutLogs(fn () => $this->save($invoice, [...$request->validated(), 'status' => 'draft']));
        $recent = Activity::forSubject($invoice)->causedBy($request->user())
            ->where('event', 'updated')->where('created_at', '>=', now()->subMinutes(15))->exists();
        if (! $recent) {
            activity('invoice')->performedOn($invoice)->causedBy($request->user())->event('updated')->log('edited the draft');
        }

        return response()->json([
            'saved_at' => now()->toIso8601String(),
            'items' => $invoice->items()->get(['id', 'description', 'quantity', 'rate', 'amount']),
        ]);
    }

    private function save(Invoice $invoice, array $data): void
    {
        DB::transaction(function () use ($invoice, $data) {
            $invoice->update([
                ...Arr::only($data, self::INVOICE_FIELDS),
                'currency' => $this->currencyFor($data['client_id']),
            ]);

            $keptIds = collect($data['items'])->pluck('id')->filter()->all();
            $invoice->items()->whereNotIn('id', $keptIds)->delete();

            foreach ($data['items'] as $item) {
                $fields = Arr::only($item, self::ITEM_FIELDS);
                $existing = isset($item['id']) ? $invoice->items()->find($item['id']) : null;

                $existing ? $existing->update($fields) : $invoice->items()->create($fields);
            }
        });
    }

    public function updateStatus(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);

        $invoice->update($request->validate(['status' => 'required|in:draft,sent,paid']));
        $this->toast("{$invoice->invoice_number} marked {$invoice->status}.");

        return back();
    }

    public function destroy(Invoice $invoice)
    {
        Gate::authorize('delete', $invoice);

        $invoice->delete();
        $this->toast("{$invoice->invoice_number} moved to the trash.", 'success', $this->undoTrash('invoice', [$invoice->id]));

        return redirect()->route('invoices.index');
    }

    public function download(Invoice $invoice)
    {
        Gate::authorize('view', $invoice);

        return Pdf::loadView('invoices.print', ['invoice' => $invoice->load(['items', 'client'])])
            ->setPaper('a4')
            ->stream("invoice_{$invoice->invoice_number}.pdf");
    }

    private function clientsFor(Request $request)
    {
        return $request->user()->clients()->orderBy('name')->get();
    }

    private function currencyFor(int|string $clientId): string
    {
        $currency = strtoupper((string) Client::whereKey($clientId)->value('currency'));

        return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'CAD';
    }
}
