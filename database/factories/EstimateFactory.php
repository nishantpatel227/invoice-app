<?php

namespace Database\Factories;

use App\Models\Estimate;

/** Same fields as an invoice, valid for 30 days instead of due. */
class EstimateFactory extends InvoiceFactory
{
    protected $model = Estimate::class;

    public function definition(): array
    {
        return [
            ...parent::definition(),
            'invoice_number' => 'EST-'.str_pad((string) $this->faker->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'status' => 'draft',
            'due_date' => null,
            'valid_until' => now()->addDays(30)->toDateString(),
        ];
    }
}
