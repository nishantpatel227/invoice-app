<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Http\Requests\InvoiceRequest;
use App\Models\Activity;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Services\InvoiceWriter;
use App\Support\ActivityPresenter;
use App\Support\BusinessDay;
use App\Support\InvoicePdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Quotes for clients. Accepted ones become invoices in one click. */
class EstimateController extends Controller
{
    use EditsDocuments;

    public function __construct(private InvoiceWriter $writer) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $saved = $this->rememberFilters($request, 'estimates', ['status']);
        $status = in_array($saved['status'] ?? 'all', ['all', 'draft', 'sent', 'accepted', 'declined'], true) ? ($saved['status'] ?? 'all') : 'all';
        $q = (string) $request->query('q', '');

        $base = fn () => $user->estimates()->search($q);

        return Inertia::render('Estimates/Index', [
            'estimates' => $base()->with('client:id,name')
                ->when($status !== 'all', fn ($query) => $query->where('status', $status))
                ->latest('date')->latest('id')
                ->paginate(15)->withQueryString(),
            'filters' => ['q' => $q, 'status' => $status],
            'counts' => collect(['all', 'draft', 'sent', 'accepted', 'declined'])
                ->mapWithKeys(fn ($s) => [$s => $s === 'all' ? $base()->count() : $base()->where('status', $s)->count()]),
        ]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Estimate::class);

        return Inertia::render('Estimates/Create', [
            ...$this->editorProps($request),
            'nextInvoiceNumber' => Estimate::nextNumberFor($request->user()->current_team_id),
            'usedNumbers' => $this->usedNumbers($request),
            'clientId' => $request->integer('client') ?: null,
        ]);
    }

    public function store(InvoiceRequest $request)
    {
        $estimate = $this->writer->create(Estimate::class, $request->user(), $request->validated());
        $this->toast("{$estimate->invoice_number} saved.".$this->renumbered($request, $estimate));

        return redirect()->route('estimates.show', $estimate);
    }

    public function show(Request $request, Estimate $estimate)
    {
        Gate::authorize('view', $estimate);
        $team = $request->user()->currentTeam;

        return Inertia::render('Estimates/Show', [
            'estimate' => $estimate->load(['items', 'client', 'convertedInvoice:id,invoice_number']),
            'business' => $team->businessProfile(),
            'portalUrl' => $estimate->status !== 'draft' && $team->canUse(Feature::Portal) ? $estimate->publicUrl() : null,
            'emailDefaults' => $this->emailDefaults($estimate, $team),
            'taxCodes' => config('taxes.codes'),
            'history' => Inertia::defer(fn () => ActivityPresenter::many(
                Activity::forSubject($estimate)->with(['causer', 'subject'])->latest('id')->take(40)->get(),
                $request->user()->id,
            )),
        ]);
    }

    public function edit(Request $request, Estimate $estimate)
    {
        Gate::authorize('update', $estimate);

        return Inertia::render('Estimates/Edit', [
            ...$this->editorProps($request, $estimate),
            'invoice' => $estimate->load('items'),
            'usedNumbers' => $this->usedNumbers($request, $estimate),
        ]);
    }

    public function update(InvoiceRequest $request, Estimate $estimate)
    {
        $this->writer->update($estimate, $request->validated());
        $this->toast("{$estimate->invoice_number} saved.");

        return redirect()->route('estimates.show', $estimate);
    }

    public function duplicate(Request $request, Estimate $estimate)
    {
        return $this->duplicateDocument($request, $estimate->load('items'));
    }

    public function autosave(InvoiceRequest $request, Estimate $estimate)
    {
        return $this->autosaveDocument($request, $estimate);
    }

    public function updateStatus(Request $request, Estimate $estimate)
    {
        Gate::authorize('update', $estimate);
        $data = $request->validate(['status' => 'required|in:draft,sent,accepted,declined']);
        abort_if($estimate->converted_invoice_id !== null, 422, 'This estimate is already an invoice.');

        $estimate->update(['status' => $data['status'], 'sent_at' => $data['status'] !== 'draft' ? ($estimate->sent_at ?? now()) : $estimate->sent_at]);
        $this->toast($data['status'] === 'draft' ? "{$estimate->invoice_number} is a draft again." : "{$estimate->invoice_number} marked {$data['status']}.");

        return back();
    }

    /** Turn the estimate into a draft invoice with the same client, lines and notes. */
    public function convert(Request $request, Estimate $estimate)
    {
        Gate::authorize('update', $estimate);
        Gate::authorize('create', Invoice::class);

        if ($estimate->converted_invoice_id && ($existing = Invoice::find($estimate->converted_invoice_id))) {
            return redirect()->route('invoices.show', $existing);
        }

        $invoice = DB::transaction(function () use ($request, $estimate) {
            $team = $request->user()->currentTeam;
            $days = (int) ($team->default_terms_days ?? 14);
            $invoice = $this->writer->create(Invoice::class, $request->user(), [
                ...$estimate->only('client_id', 'to_name', 'to_email', 'to_address', 'ship_to', 'discount', 'discount_type', 'currency'),
                'from_name' => $estimate->from_name,
                'invoice_number' => Invoice::nextNumberFor($team->id),
                'date' => BusinessDay::today()->toDateString(),
                'due_date' => BusinessDay::today()->addDays($days)->toDateString(),
                'payment_terms' => $days === 0 ? 'Due on receipt' : "Net {$days}",
                'po_number' => $estimate->po_number,
                'shipping' => $estimate->shipping,
                'tax_percent' => $estimate->tax_percent,
                'tax_name' => $estimate->tax_name,
                'quantity_label' => $estimate->quantity_label,
                'notes' => $estimate->notes,
                'terms' => $team->default_terms ?? '',
                'status' => 'draft',
                'items' => $estimate->items->map(fn ($i) => $i->only('description', 'quantity', 'rate', 'tax_code', 'product_id'))->all(),
            ]);
            $invoice->forceFill(['estimate_id' => $estimate->id])->save();
            $estimate->update(['status' => 'accepted', 'converted_invoice_id' => $invoice->id]);
            activity('estimate')->performedOn($estimate)->causedBy($request->user())->event('converted')
                ->log("turned {$estimate->invoice_number} into {$invoice->invoice_number}");

            return $invoice;
        });

        $this->toast("{$invoice->invoice_number} created from {$estimate->invoice_number}. Check it over, then send it.");

        return redirect()->route('invoices.edit', $invoice);
    }

    public function destroy(Estimate $estimate)
    {
        Gate::authorize('delete', $estimate);

        $estimate->delete();
        $this->toast("{$estimate->invoice_number} moved to the trash.", 'success', $this->undoTrash('estimate', [$estimate->id]));

        return redirect()->route('estimates.index');
    }

    public function download(Estimate $estimate)
    {
        Gate::authorize('view', $estimate);

        return InvoicePdf::stream($estimate);
    }
}
