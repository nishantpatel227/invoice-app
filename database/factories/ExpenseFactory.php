<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => fn () => User::factory()->create()->current_team_id,
            'date' => $this->faker->dateTimeBetween('-60 days')->format('Y-m-d'),
            'vendor' => $this->faker->randomElement(['Staples', 'Air Canada', 'Adobe', 'Bell', 'Petro-Canada', 'Home Depot']),
            'category' => $this->faker->randomElement(array_keys(config('expenses.categories'))),
            'description' => $this->faker->optional()->sentence(4),
            'amount' => $this->faker->randomElement([12.5, 48, 89.99, 240, 615.3]),
            'tax_amount' => 0,
            'currency' => 'CAD',
            'billable' => false,
        ];
    }

    /** Billable to a client in the same team. */
    public function billableTo(Client $client): static
    {
        return $this->state(['team_id' => $client->team_id, 'client_id' => $client->id, 'billable' => true, 'currency' => $client->currency ?: 'CAD']);
    }
}
