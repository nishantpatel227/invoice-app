<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Estimate;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\User;
use App\Support\InvoiceTotals;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Saves an invoice or estimate with its lines. Totals and tax are always worked out here, never trusted from the browser. */
class InvoiceWriter
{
    /** The most the money columns hold (decimal 10,2). */
    public const MAX_AMOUNT = 99_999_999.99;

    private const FIELDS = [
        'from_name', 'client_id', 'invoice_number', 'date', 'due_date', 'valid_until', 'payment_terms',
        'po_number', 'ship_to', 'discount', 'discount_type', 'shipping', 'deposit', 'deposit_type', 'notes', 'terms', 'status',
    ];

    /**
     * With auto_number, a number someone else just took is swapped for the next free one.
     *
     * @param  class-string<Invoice>  $class
     */
    public function create(string $class, User $user, array $data): Invoice
    {
        for ($tries = ($data['auto_number'] ?? false) ? 4 : 0; ; $tries--) {
            try {
                return DB::transaction(function () use ($class, $user, $data) {
                    $doc = new $class(['team_id' => $user->current_team_id, 'user_id' => $user->id]);

                    return $this->fill($doc, $data);
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($tries <= 0) {
                    throw $e;
                }
                $data['invoice_number'] = $class::nextNumberFor($user->current_team_id);
            }
        }
    }

    public function update(Invoice $doc, array $data): Invoice
    {
        return DB::transaction(fn () => $this->fill($doc, $data));
    }

    private function fill(Invoice $doc, array $data): Invoice
    {
        $items = array_values($data['items']);
        // The invoice's own rate: for lines with the "custom" code, or, on older invoices with no line taxes, for everything
        $usesCodes = collect($items)->contains(fn ($i) => ! empty($i['tax_code']));
        $usesCustom = collect($items)->contains(fn ($i) => ($i['tax_code'] ?? null) === 'custom');
        $rate = $usesCodes && ! $usesCustom ? 0.0 : (float) ($data['tax_percent'] ?? $doc->tax_percent ?? 0);
        $taxName = $rate > 0 ? (trim((string) ($data['tax_name'] ?? $doc->tax_name ?? '')) ?: null) : null;
        $discountType = ($data['discount_type'] ?? $doc->discount_type ?? 'percent') === 'amount' ? 'amount' : 'percent';
        $data['discount_type'] = $discountType;
        // An emptied box means none; the columns can't hold null
        foreach (['discount', 'shipping', 'deposit'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] ??= 0;
            }
        }
        if ($doc instanceof Estimate) {
            unset($data['deposit']);
        }
        $data['deposit_type'] = ($data['deposit_type'] ?? $doc->deposit_type ?? 'percent') === 'amount' ? 'amount' : 'percent';
        $totals = InvoiceTotals::calculate($items, (float) ($data['discount'] ?? 0), (float) ($data['shipping'] ?? 0), $rate, $taxName, $discountType);
        $totals['total'] = round($totals['total'] + (float) $doc->late_fee, 2); // a late fee stays through edits

        if (max([$totals['subtotal'], $totals['total'], ...$totals['lines']]) > self::MAX_AMOUNT) {
            throw ValidationException::withMessages(['items' => 'An invoice can total at most 99,999,999.99. Check the quantities and rates.']);
        }

        $status = $data['status'] ?? $doc->status ?? 'draft';
        if (! $doc instanceof Estimate && $status === 'paid' && $doc->status !== 'paid') {
            $status = 'sent'; // paid comes from payments, not the editor
        }

        // A saved client wins; otherwise the typed name, email and address are kept
        $billTo = ! empty($data['client_id'])
            ? ['to_name' => null, 'to_email' => null, 'to_address' => null]
            : ['client_id' => null, ...Arr::only($data, ['to_name', 'to_email', 'to_address'])];

        $doc->fill([
            ...Arr::only($data, self::FIELDS),
            ...(array_key_exists('client_id', $data) || array_key_exists('to_name', $data) ? $billTo : []),
            'status' => $status,
            'from_name' => $data['from_name'] ?? $doc->from_name ?? '',
            'quantity_label' => $data['quantity_label'] ?? $doc->quantity_label ?? 'qty',
            'currency' => $this->currencyFor($data, $doc),
            'tax_percent' => $rate,
            'tax_name' => $taxName,
            'subtotal' => $totals['subtotal'],
            'tax_total' => $totals['tax_total'],
            'tax_breakdown' => $totals['taxes'],
            'total' => $totals['total'],
        ]);
        if ($status !== 'draft' && ! $doc->sent_at) {
            $doc->sent_at = now();
        }
        $doc->save();

        $keep = collect($items)->pluck('id')->filter()->all();
        $doc->items()->whereNotIn('id', $keep)->delete();

        foreach ($items as $n => $item) {
            $fields = [
                'description' => (string) ($item['description'] ?? ''),
                'quantity' => (float) ($item['quantity'] ?? 0),
                'rate' => (float) ($item['rate'] ?? 0),
                'amount' => $totals['lines'][$n],
                'tax_code' => $item['tax_code'] ?? null,
                'product_id' => $item['product_id'] ?? null,
                'position' => $n,
            ];
            $existing = isset($item['id']) ? $doc->items()->find($item['id']) : null;
            if ($existing) {
                $existing->update($fields);

                continue;
            }

            // A new line can bill one of this client's unbilled expenses: from ExpenseBiller, or a removed line
            // brought back with Undo. The conditional update means only one line ever gets it.
            $line = $doc->items()->create($fields);
            if (! empty($item['expense_id']) && ! $doc instanceof Estimate) {
                $claimed = Expense::whereKey($item['expense_id'])->where('team_id', $doc->team_id)
                    ->where('client_id', $doc->client_id)->where('currency', $doc->currency)
                    ->unbilled()->update(['invoice_item_id' => $line->id]);
                if ($claimed) {
                    $line->update(['expense_id' => $item['expense_id']]);
                }
            }
        }

        // A new total can settle (or reopen) an invoice that already has payments
        if (! $doc instanceof Estimate && $doc->payments()->exists()) {
            $doc->refreshPayments();
        }

        return $doc;
    }

    /**
     * The client's currency, else the business's. A saved invoice keeps its own when nobody is picked as the client,
     * and once it's sent (the client changing currency later doesn't change what they were billed). Same in the editor.
     */
    private function currencyFor(array $data, Invoice $doc): string
    {
        $clientId = array_key_exists('client_id', $data) ? $data['client_id'] : $doc->client_id;
        $sameClient = (int) $clientId === (int) $doc->client_id;
        if ($doc->exists && $doc->currency && (! $clientId || ($sameClient && $doc->getOriginal('status') !== 'draft'))) {
            return $doc->currency;
        }

        $currency = strtoupper((string) Client::withTrashed()->whereKey($clientId)->value('currency'));
        if (preg_match('/^[A-Z]{3}$/', $currency)) {
            return $currency;
        }
        $default = strtoupper((string) ($data['currency'] ?? $doc->team?->default_currency ?? 'CAD'));

        return preg_match('/^[A-Z]{3}$/', $default) ? $default : 'CAD';
    }
}
