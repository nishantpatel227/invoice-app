<?php

namespace App\Http\Requests;

use App\Models\Client;
use Illuminate\Foundation\Http\FormRequest;

class ClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $client = $this->route('client');

        return $client === null
            ? $this->user()->can('create', Client::class)
            : $this->user()->can('update', $client);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('currency')) {
            $this->merge(['currency' => strtoupper(trim($this->input('currency')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => 'required|in:individual,business',
            'name' => 'required|string|max:255',
            'company_name' => 'nullable|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone_personal' => 'nullable|string|max:20',
            'phone_business' => 'nullable|string|max:20',
            'phone_extension' => 'nullable|string|max:10',
            'billing_address_line1' => 'nullable|string|max:255',
            'billing_address_line2' => 'nullable|string|max:255',
            'billing_city' => 'nullable|string|max:100',
            'billing_state' => 'nullable|string|max:100',
            'billing_postal_code' => 'nullable|string|max:20',
            'billing_country' => 'nullable|string|max:100',
            'shipping_address_line1' => 'nullable|string|max:255',
            'shipping_address_line2' => 'nullable|string|max:255',
            'shipping_city' => 'nullable|string|max:100',
            'shipping_state' => 'nullable|string|max:100',
            'shipping_postal_code' => 'nullable|string|max:20',
            'shipping_country' => 'nullable|string|max:100',
            'tax_number' => 'nullable|string|max:50',
            'currency' => 'nullable|string|size:3|alpha',
            'notes' => 'nullable|string|max:5000',
            'receive_email' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ];
    }

    /** Error messages name the box as it's labelled, e.g. "The postal code field…" */
    public function attributes(): array
    {
        $names = ['address_line1' => 'address', 'address_line2' => 'address line 2', 'city' => 'city', 'state' => 'province or state', 'postal_code' => 'postal code', 'country' => 'country'];

        return [
            'phone_personal' => 'phone', 'phone_business' => 'phone', 'phone_extension' => 'extension',
            ...collect($names)->flatMap(fn ($name, $key) => ["billing_{$key}" => $name, "shipping_{$key}" => "shipping {$name}"])->all(),
        ];
    }
}
