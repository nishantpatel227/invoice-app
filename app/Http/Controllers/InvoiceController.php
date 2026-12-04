<?php

namespace App\Http\Controllers;

use App\Http\Requests\InvoiceRequest;
use App\Models\Client;
use App\Models\Invoice;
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

    public function index(Request $request)
    {
        return Inertia::render('Invoices/Index', [
            'invoices' => $request->user()->invoices()->with('client')->latest()->get(),
            'title' => 'Invoices',
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('Invoices/Create', [
            'user' => $request->user(),
            'nextInvoiceNumber' => Invoice::nextNumberFor($request->user()->id),
            'clients' => $this->clientsFor($request),
        ]);
    }

    public function store(InvoiceRequest $request)
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $data) {
            $invoice = $request->user()->invoices()->create([
                ...Arr::only($data, self::INVOICE_FIELDS),
                'from_name' => $data['from_name'] ?? '',
                'currency' => $this->currencyFor($data['client_id']),
            ]);

            foreach ($data['items'] as $item) {
                $invoice->items()->create(Arr::only($item, self::ITEM_FIELDS));
            }
        });

        return redirect()->route('invoices.index')->with('success', 'Invoice created successfully.');
    }

    public function show(Invoice $invoice)
    {
        Gate::authorize('view', $invoice);

        return Inertia::render('Invoices/Show', [
            'invoice' => $invoice->load(['items', 'client']),
            'user' => auth()->user(),
        ]);
    }

    public function edit(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);

        return Inertia::render('Invoices/Edit', [
            'invoice' => $invoice->load('items'),
            'clients' => $this->clientsFor($request),
            'user' => $request->user(),
        ]);
    }

    public function update(InvoiceRequest $request, Invoice $invoice)
    {
        $data = $request->validated();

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

        return redirect()->route('invoices.index')->with('success', 'Invoice updated successfully.');
    }

    public function updateStatus(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);

        $invoice->update($request->validate(['status' => 'required|in:draft,sent,paid']));

        return back()->with('success', 'Invoice status updated successfully.');
    }

    public function destroy(Invoice $invoice)
    {
        Gate::authorize('delete', $invoice);

        DB::transaction(function () use ($invoice) {
            $invoice->items()->delete();
            $invoice->delete();
        });

        return redirect()->route('invoices.index')->with('success', 'Invoice deleted successfully.');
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
        return Client::where('user_id', $request->user()->id)->orderBy('name')->get();
    }

    private function currencyFor(int|string $clientId): string
    {
        $currency = strtoupper((string) Client::whereKey($clientId)->value('currency'));

        return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'CAD';
    }
}
