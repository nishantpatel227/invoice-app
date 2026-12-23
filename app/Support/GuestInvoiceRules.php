<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Validation\Rule;

/**
 * Validation for an invoice made in the free generator: when downloading its PDF, and
 * (as a draft, where nothing is required yet) when saving it to an account.
 */
class GuestInvoiceRules
{
    /** @return array<string, mixed> */
    public static function rules(bool $amountDiscount = false, bool $draft = false): array
    {
        $required = $draft ? 'nullable' : 'required';

        return [
            'from_name' => [$required, 'string', 'max:160'],
            'from_address' => ['nullable', 'string', 'max:500'],
            'tax_number' => ['nullable', 'string', 'max:60'],
            'to_name' => [$required, 'string', 'max:160'],
            'to_address' => ['nullable', 'string', 'max:500'],
            'ship_to' => ['nullable', 'string', 'max:255'],
            'invoice_number' => [$required, 'string', 'max:60'],
            'po_number' => ['nullable', 'string', 'max:60'],
            'date' => [$required, 'date_format:Y-m-d'],
            'payment_terms' => ['nullable', 'string', 'max:60'],
            'due_date' => ['nullable', 'date_format:Y-m-d', ...($draft ? [] : ['after_or_equal:date'])],
            'currency' => [$required, 'regex:/^[A-Z]{3}$/'],
            'discount_type' => ['nullable', Rule::in(['percent', 'amount'])],
            'discount' => ['nullable', 'numeric', $amountDiscount ? 'between:0,10000000' : 'between:0,100', 'decimal:0,2'],
            'amount_paid' => ['nullable', 'numeric', 'between:0,100000000', 'decimal:0,2'],
            'shipping' => ['nullable', 'numeric', 'between:0,10000000'],
            'tax_percent' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,3'],
            'tax_name' => ['nullable', 'string', 'max:40'],
            'quantity_label' => ['nullable', Rule::in(array_keys(Invoice::QUANTITY_LABELS))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'items' => [$required, 'array', $draft ? 'min:0' : 'min:1', 'max:30'],
            'items.*' => ['required', 'array:description,quantity,rate,tax_code'],
            'items.*.description' => [$required, 'string', 'max:300'],
            'items.*.quantity' => [$required, 'numeric', 'between:0,100000', 'decimal:0,2', ...($draft ? [] : ['min:0.01'])],
            'items.*.rate' => [$required, 'numeric', 'between:0,1000000', 'decimal:0,2'],
            'items.*.tax_code' => ['required', Rule::in(array_keys(config('taxes.codes')))],
        ];
    }
}
