<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\RecurringProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringProfile>
 */
class RecurringProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'team_id' => fn (array $attributes) => User::find($attributes['user_id'])?->current_team_id,
            'client_id' => fn (array $attributes) => Client::factory()->state(['user_id' => $attributes['user_id'], 'team_id' => $attributes['team_id']]),
            'name' => 'Monthly retainer',
            'frequency' => 'month',
            'next_run_on' => today()->addMonth()->toDateString(),
            'ends_on' => null,
            'auto_send' => false,
            'is_active' => true,
            'template' => [
                'from_name' => $this->faker->company(),
                'payment_terms' => 'Net 14',
                'discount' => 0,
                'shipping' => 0,
                'tax_percent' => 0,
                'notes' => 'Thanks for your business.',
                'terms' => null,
                'terms_days' => 14,
                'items' => [['description' => 'Monthly retainer', 'quantity' => 1, 'rate' => 1500, 'tax_code' => 'hst13', 'product_id' => null]],
            ],
        ];
    }

    public function due(): static
    {
        return $this->state(['next_run_on' => today()->toDateString()]);
    }

    public function paused(): static
    {
        return $this->state(['is_active' => false]);
    }
}
