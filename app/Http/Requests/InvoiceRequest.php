<?php

namespace App\Http\Requests;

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
            'client_id' => ['required', Rule::exists('clients', 'id')->where('team_id', $teamId)->whereNull('deleted_at')],
            'invoice_number' => [
                'required', 'string', 'max:255',
                Rule::unique('invoices')->where('team_id', $teamId)->ignore($this->document()?->id),
            ],
            'date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:date',
            'valid_until' => 'nullable|date|after_or_equal:date',
            'payment_terms' => 'nullable|string|max:255',
            'po_number' => 'nullable|string|max:255',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'discount' => 'nullable|numeric|min:0|max:100',
            'shipping' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:5000',
            'terms' => 'nullable|string|max:5000',
            'status' => ['required', Rule::in($this->isEstimate() ? Estimate::STATUSES : ['draft', 'sent', 'paid'])],
            'items' => 'required|array|min:1|max:200',
            'items.*.id' => 'nullable|integer',
            'items.*.description' => 'required|string|max:2000',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.rate' => 'required|numeric|min:0',
            'items.*.tax_code' => ['nullable', 'string', Rule::in(array_keys(config('taxes.codes')))],
            'items.*.product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('team_id', $teamId)],
        ];
    }

    public function messages(): array
    {
        return [
            'invoice_number.unique' => 'Another invoice or estimate already uses this number (check the trash too).',
            'client_id.exists' => 'Choose one of your clients.',
        ];
    }
}
