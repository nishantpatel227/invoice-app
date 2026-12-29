<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Http\Requests\InvoiceRequest;
use App\Models\Activity;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\RecurringProfile;
use App\Services\InvoiceWriter;
use App\Services\LateFees;
use App\Support\ActivityPresenter;
use App\Support\BusinessDay;
use App\Support\DateRange;
use App\Support\InvoicePdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class InvoiceController extends Controller
{
    use EditsDocuments;

    private const SORTS = [
        'number' => 'invoice_number',
        'date' => 'date',
        'due' => 'due_date',
        'total' => 'total',
        'created' => 'created_at',
    ];

    public function __construct(private InvoiceWriter $writer) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $saved = $this->rememberFilters($request, 'invoices', ['status', 'client', 'sort', 'dir']);
        $filters = [
            'q' => (string) $request->query('q', ''),
            'status' => (string) ($saved['status'] ?? 'all'),
            'client' => (int) ($saved['client'] ?? 0) ?: null,
            // Not remembered: a date from last week would hide new invoices without saying why
            'period' => (string) $request->query('period', ''),
            'from' => DateRange::day($request->query('from'))?->toDateString() ?? '',
            'to' => DateRange::day($request->query('to'))?->toDateString() ?? '',
            'sort' => array_key_exists($saved['sort'] ?? '', self::SORTS) ? $saved['sort'] : 'created',
            'dir' => ($saved['dir'] ?? null) === 'asc' ? 'asc' : 'desc',
        ];

        // Issued in the period; a custom one may have only one end
        [$from, $to] = $filters['period'] === 'custom'
            ? [$filters['from'], $filters['to']]
            : array_map(fn ($day) => $day->toDateString(), DateRange::named($filters['period']) ?? []) + ['', ''];
        $base = fn () => $user->invoices()->search($filters['q'])
            ->when($filters['client'], fn ($q, $id) => $q->where('client_id', $id))
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to));

        $invoices = $base()
            ->with('client:id,name,company_name')
            ->displayStatus($filters['status'])
            ->orderBy(self::SORTS[$filters['sort']], $filters['dir'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Invoices/Index', [
            'invoices' => $invoices,
            'filters' => $filters,
            'counts' => collect(['all', 'draft', 'unpaid', 'sent', 'partial', 'overdue', 'paid'])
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

            return back();
        }

        $changed = DB::transaction(fn () => $invoices->filter(fn (Invoice $i) => $this->changeStatus($request, $i, $data['action']))->count());
        $skipped = $count - $changed;
        $one = $skipped === 1;
        $why = $data['action'] === 'paid' ? ($one ? 'it’s' : 'they’re').' already paid' : ($one ? 'it has' : 'they have').' payments';
        $this->toast(
            ($changed ? $changed.' '.str('invoice')->plural($changed).' marked '.$data['action'].'.' : 'Nothing changed.')
                .($skipped ? " {$skipped} skipped because {$why}." : ''),
            $changed ? 'success' : 'info',
        );

        return back();
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Invoice::class);

        return Inertia::render('Invoices/Create', [
            ...$this->editorProps($request),
            'nextInvoiceNumber' => Invoice::nextNumberFor($request->user()->current_team_id),
            'usedNumbers' => $this->usedNumbers($request),
            'clientId' => $request->integer('client') ?: null,
        ]);
    }

    public function store(InvoiceRequest $request)
    {
        $invoice = $this->writer->create(Invoice::class, $request->user(), $request->validated());
        $this->toast("{$invoice->invoice_number} saved".($invoice->status === 'sent' ? ' and marked sent.' : '.').$this->renumbered($request, $invoice));

        return $this->afterSave($request, $invoice);
    }

    private function afterSave(InvoiceRequest $request, Invoice $invoice)
    {
        if ($invoice->status === 'draft' && $request->boolean('compose_email')) {
            Inertia::flash('composeInvoice', $invoice->id);
        }

        return redirect()->route('invoices.show', $invoice);
    }

    public function show(Request $request, Invoice $invoice)
    {
        Gate::authorize('view', $invoice);
        $team = $request->user()->currentTeam;

        return Inertia::render('Invoices/Show', [
            'invoice' => $invoice->load(['items', 'client', 'estimate:id,invoice_number']),
            'business' => $team->businessProfile(),
            'payments' => $invoice->payments()->with('user:id,name')->get(),
            'attachments' => $invoice->attachments()->get()->map(fn ($a) => [...$a->only('id', 'name', 'size'), 'url' => route('attachments.show', [$invoice, $a])]),
            'lateFeeSuggested' => LateFees::suggested($invoice),
            'paymentMethods' => Payment::METHODS,
            'portalUrl' => $invoice->status !== 'draft' && $team->canUse(Feature::Portal) ? $invoice->publicUrl() : null,
            'payUrl' => $invoice->canBePaidOnline() ? $invoice->payUrl() : null,
            'emailDefaults' => $this->emailDefaults($invoice, $team),
            'recurring' => $invoice->recurring_profile_id ? RecurringProfile::whereKey($invoice->recurring_profile_id)->first(['id', 'name', 'frequency', 'next_run_on', 'ends_on', 'auto_send', 'is_active']) : null,
            'frequencies' => RecurringProfile::FREQUENCIES,
            'taxCodes' => config('taxes.codes'),
            'history' => Inertia::defer(fn () => ActivityPresenter::many(
                Activity::forSubject($invoice)->with(['causer', 'subject'])->latest('id')->take(40)->get(),
                $request->user()->id,
            )),
        ]);
    }

    public function edit(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);

        return Inertia::render('Invoices/Edit', [
            ...$this->editorProps($request, $invoice),
            'invoice' => $invoice->load('items'),
            'usedNumbers' => $this->usedNumbers($request, $invoice),
        ]);
    }

    public function update(InvoiceRequest $request, Invoice $invoice)
    {
        $this->writer->update($invoice, $request->validated());
        $this->toast("{$invoice->invoice_number} saved.");

        return $this->afterSave($request, $invoice);
    }

    public function duplicate(Request $request, Invoice $invoice)
    {
        return $this->duplicateDocument($request, $invoice->load('items'));
    }

    /** Autosave for drafts: same rules as update, answers with JSON instead of a redirect. */
    public function autosave(InvoiceRequest $request, Invoice $invoice)
    {
        return $this->autosaveDocument($request, $invoice);
    }

    public function updateStatus(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);
        $data = $request->validate(['status' => 'required|in:draft,sent,paid']);

        if ($this->changeStatus($request, $invoice, $data['status'])) {
            $this->toast($data['status'] === 'draft' ? "{$invoice->invoice_number} is a draft again." : "{$invoice->invoice_number} marked {$data['status']}.");
        } elseif ($data['status'] === 'paid') {
            $this->toast("{$invoice->invoice_number} is already paid.", 'info');
        } else {
            $this->toast("{$invoice->invoice_number} has payments. Remove them before marking it {$data['status']}.", 'error');
        }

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

        return InvoicePdf::stream($invoice);
    }

    /** "Mark paid" records a payment for what's left; the payment marks it paid. False when nothing changed. */
    private function changeStatus(Request $request, Invoice $invoice, string $status): bool
    {
        if ($status === 'paid' && $invoice->status === 'paid') {
            return false;
        }
        if ($status === 'paid') {
            if ($invoice->balance > 0) {
                $invoice->payments()->create([
                    'team_id' => $invoice->team_id, 'user_id' => $request->user()->id, 'amount' => $invoice->balance,
                    'paid_at' => BusinessDay::today(), 'method' => 'other', 'notes' => 'Marked as paid',
                ]);
            } else {
                $invoice->update(['status' => 'paid', 'paid_at' => $invoice->paid_at ?? now()]);
            }

            return true;
        }

        // Payments decide paid; they're removed from the Payments panel, not by changing the status
        if (in_array($status, ['draft', 'sent'], true) && $invoice->payments()->exists()) {
            return false;
        }

        $invoice->update(['status' => $status, 'sent_at' => $status === 'sent' ? ($invoice->sent_at ?? now()) : $invoice->sent_at]);

        return true;
    }
}
