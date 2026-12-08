<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Support\DailyCount;
use App\Support\InvoicePdf;
use App\Support\InvoiceTotals;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class GuestInvoiceController extends Controller
{
    public function show()
    {
        return Inertia::render('GuestInvoice', ['taxCodes' => config('taxes.codes')]);
    }

    public function download(Request $request)
    {
        $data = $request->validate([
            'from_name' => ['required', 'string', 'max:160'],
            'from_address' => ['nullable', 'string', 'max:500'],
            'tax_number' => ['nullable', 'string', 'max:60'],
            'to_name' => ['required', 'string', 'max:160'],
            'to_address' => ['nullable', 'string', 'max:500'],
            'invoice_number' => ['required', 'string', 'max:60'],
            'date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'discount' => ['nullable', 'numeric', 'between:0,100'],
            'shipping' => ['nullable', 'numeric', 'between:0,10000000'],
            'tax_percent' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,3'],
            'tax_name' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*' => ['required', 'array:description,quantity,rate,tax_code'],
            'items.*.description' => ['required', 'string', 'max:300'],
            'items.*.quantity' => ['required', 'numeric', 'between:0.01,100000', 'decimal:0,2'],
            'items.*.rate' => ['required', 'numeric', 'between:0,1000000', 'decimal:0,2'],
            'items.*.tax_code' => ['required', Rule::in(array_keys(config('taxes.codes')))],
            'logo' => ['nullable', 'file', 'mimetypes:image/png,image/jpeg', 'max:500', 'dimensions:max_width=2000,max_height=2000'],
        ]);

        if (collect($data['items'])->contains('tax_code', 'custom') && (float) ($data['tax_percent'] ?? 0) <= 0) {
            throw ValidationException::withMessages([
                'tax_percent' => 'Enter a custom tax rate greater than zero.',
            ]);
        }

        $totals = InvoiceTotals::calculate(
            $data['items'],
            (float) ($data['discount'] ?? 0),
            (float) ($data['shipping'] ?? 0),
            (float) ($data['tax_percent'] ?? 0),
            $data['tax_name'] ?? null,
        );

        $invoice = new Invoice([
            ...Arr::except($data, ['items', 'logo', 'from_address', 'tax_number']),
            'status' => 'draft',
            'subtotal' => $totals['subtotal'],
            'shipping' => $totals['shipping'],
            'tax_breakdown' => $totals['taxes'],
            'total' => $totals['total'],
        ]);
        $invoice->setRelation('payments', collect());
        $invoice->setRelation('items', collect($data['items'])->values()->map(
            fn (array $item, int $index) => (object) [...$item, 'amount' => $totals['lines'][$index]],
        ));

        $upload = $request->file('logo');
        $logo = $upload ? 'data:'.$upload->getMimeType().';base64,'.base64_encode($upload->get()) : null;

        $pdf = InvoicePdf::render($invoice, [
            'name' => $data['from_name'],
            'address' => preg_split('/\R/', $data['from_address'] ?? '', -1, PREG_SPLIT_NO_EMPTY),
            'tax_number' => $data['tax_number'] ?? null,
        ], $logo, guest: true)->download(InvoicePdf::filename($invoice))->withHeaders([
            'Cache-Control' => 'no-store, private',
        ]);

        DailyCount::increment(DailyCount::GUEST_PDF);

        return $pdf;
    }
}
