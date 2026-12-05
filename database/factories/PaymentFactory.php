<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Money received against an invoice. Saving one updates the invoice's amount paid and status.
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory()->state(['status' => 'sent']),
            'team_id' => fn (array $attributes) => Invoice::withoutGlobalScopes()->find($attributes['invoice_id'])?->team_id,
            'amount' => $this->faker->randomFloat(2, 20, 500),
            'paid_at' => $this->faker->dateTimeBetween('-60 days')->format('Y-m-d'),
            'method' => $this->faker->randomElement(['etransfer', 'cheque', 'card', 'cash']),
            'reference' => $this->faker->optional()->bothify('REF-####'),
        ];
    }
}
