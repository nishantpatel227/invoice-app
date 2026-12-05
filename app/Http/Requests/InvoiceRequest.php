<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice === null
            ? $this->user()->can('create', Invoice::class)
            : $this->user()->can('update', $invoice);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $teamId = $this->user()->current_team_id;
        $invoice = $this->route('invoice');

        return [
            'from_name' => 'nullable|string|max:255',
            'client_id' => ['required', Rule::exists('clients', 'id')->where('team_id', $teamId)],
            'invoice_number' => [
                'required', 'string', 'max:255',
                Rule::unique('invoices')->where('team_id', $teamId)->ignore($invoice?->id),
            ],
            'date' => 'nullable|date',
            'due_date' => 'nullable|date|after_or_equal:date',
            'payment_terms' => 'nullable|string|max:255',
            'po_number' => 'nullable|string|max:255',
            'subtotal' => 'required|numeric',
            'tax_percent' => 'required|numeric|min:0',
            'discount' => 'required|numeric|min:0',
            'shipping' => 'required|numeric|min:0',
            'total' => 'required|numeric',
            'notes' => 'nullable|string',
            'terms' => 'nullable|string',
            'status' => 'required|in:draft,sent,paid',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|integer',
            'items.*.description' => 'required|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.rate' => 'required|numeric|min:0',
            'items.*.amount' => 'required|numeric|min:0',
        ];
    }

    public function messages(): array
    {
        return [
            'invoice_number.unique' => 'Another invoice already uses this number (check the trash too).',
            'client_id.exists' => 'Choose one of your clients.',
        ];
    }
}
