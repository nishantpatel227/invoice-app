<?php

namespace App\Http\Requests;

use App\Enums\Feature;
use App\Models\Estimate;
use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Saving an invoice or an estimate (the routes' {invoice} or {estimate}). */
class InvoiceRequest extends FormRequest
{
    private function document(): ?Invoice
    {
        return $this->route('invoice') ?? $this->route('estimate');
    }

    private function isEstimate(): bool
    {
        return $this->route('estimate') !== null || str_starts_with((string) $this->route()?->getName(), 'estimates.');
    }

    public function authorize(): bool
    {
        $doc = $this->document();

        return $doc === null
            ? $this->user()->can('create', $this->isEstimate() ? Estimate::class : Invoice::class)
            : $this->user()->can('update', $doc);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $teamId = $this->user()->current_team_id;

        return [
            'from_name' => 'nullable|string|max:255',
            // A saved client, or a typed name (and optional email and address) for one-off jobs
            'client_id' => [
                'nullable', 'required_without:to_name', // One in the trash only stays on the document it's already on
                Rule::exists('clients', 'id')->where('team_id', $teamId)
                    ->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('id', $this->document()?->client_id ?? 0)),
                // Free plan: one of its few clients (Team::usableIds), or the one the document already had
                function ($attribute, $value, $fail) {
                    $usable = $this->user()->currentTeam->usableIds(Feature::Clients);
                    if ($value && $usable !== null && ! in_array((int) $value, $usable, true) && (int) $value !== $this->document()?->client_id) {
                        $fail(Feature::Clients->upgradeMessage().' Or type the name and address under Bill to.');
                    }
                },
            ],
            'to_name' => 'nullable|string|max:255',
            'to_email' => 'nullable|email|max:255',
            'to_address' => 'nullable|string|max:1000',
            'invoice_number' => [
                'required', 'string', 'max:255',
                // A new document still on the suggested number gets the next free one instead (InvoiceWriter::create)
                ...($this->document() === null && $this->boolean('auto_number') ? [] : [Rule::unique('invoices')->where('team_id', $teamId)->ignore($this->document()?->id)]),
            ],
            'auto_number' => 'boolean',
            'date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:date',
            'valid_until' => 'nullable|date|after_or_equal:date',
            'payment_terms' => 'nullable|string|max:255',
            'po_number' => 'nullable|string|max:255',
            'ship_to' => 'nullable|string|max:255',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'tax_name' => 'nullable|string|max:40',
            'discount_type' => 'nullable|in:percent,amount',
            'discount' => ['nullable', 'numeric', 'min:0', $this->input('discount_type') === 'amount' ? 'max:99999999' : 'max:100'],
            'shipping' => 'nullable|numeric|min:0',
            'deposit_type' => 'nullable|in:percent,amount',
            'deposit' => [
                'nullable', 'numeric', 'min:0', $this->input('deposit_type') === 'amount' ? 'max:99999999' : 'max:100',
                // Free plan: an invoice keeps the deposit it already had
                function ($attribute, $value, $fail) {
                    $same = (float) $value === (float) $this->document()?->deposit && $this->input('deposit_type') === $this->document()?->deposit_type;
                    if ((float) $value > 0 && ! $same && ! $this->user()->currentTeam->canUse(Feature::Deposits)) {
                        $fail(Feature::Deposits->upgradeMessage());
                    }
                },
            ],
            'quantity_label' => ['nullable', Rule::in(array_keys(Invoice::QUANTITY_LABELS))],
            'notes' => 'nullable|string|max:5000',
            'terms' => 'nullable|string|max:5000',
            'status' => ['required', Rule::in($this->isEstimate() ? Estimate::STATUSES : ['draft', 'sent', 'paid'])],
            'items' => 'required|array|min:1|max:200',
            'items.*.id' => 'nullable|integer',
            'items.*.description' => 'required|string|max:2000',
            'items.*.quantity' => 'required|numeric|min:0|max:999999.99',
            'items.*.rate' => 'required|numeric|min:0|max:99999999.99',
            'items.*.tax_code' => ['nullable', 'string', Rule::in(array_keys(config('taxes.codes')))],
            'items.*.expense_id' => 'nullable|integer', // InvoiceWriter decides whether the line may bill it
            'items.*.product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('team_id', $teamId)],
        ];
    }

    /** A line set to "Custom rate" needs the rate. */
    public function after(): array
    {
        return [function ($validator) {
            $custom = collect($this->input('items', []))->contains(fn ($i) => is_array($i) && ($i['tax_code'] ?? null) === 'custom');
            if ($custom && (float) $this->input('tax_percent') <= 0) {
                $validator->errors()->add('tax_percent', 'Enter the custom tax rate, or choose another tax for those lines.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'invoice_number.unique' => 'Another invoice or estimate already uses this number (check the trash too).',
            'client_id.exists' => 'Choose one of your clients.',
            'items.*.description.required' => 'Add a description.',
            'discount.max' => $this->input('discount_type') === 'amount' ? 'That discount is too large.' : 'A discount can be at most 100%.',
            'deposit.max' => $this->input('deposit_type') === 'amount' ? 'That deposit is too large.' : 'A deposit can be at most 100%.',
            'client_id.required_without' => 'Choose a client, or type who you’re billing.',
        ];
    }

    /** Error messages name the box as it's labelled */
    public function attributes(): array
    {
        return [
            'date' => 'issue date', 'from_name' => 'from', 'to_name' => 'name', 'to_email' => 'email', 'to_address' => 'address', 'po_number' => 'PO number',
            'items.*.description' => 'description', 'items.*.quantity' => 'quantity', 'items.*.rate' => 'rate', 'items.*.tax_code' => 'tax',
        ];
    }
}
