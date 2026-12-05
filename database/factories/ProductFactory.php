<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'team_id' => fn () => User::factory()->create()->current_team_id,
            'name' => $this->faker->randomElement(['Design', 'Development', 'Consulting', 'Copywriting', 'Hosting', 'Support plan']).' '.$this->faker->word(),
            'description' => $this->faker->optional()->sentence(),
            'unit_price' => $this->faker->randomElement([45, 75, 95, 120, 150, 650, 1200]),
            'unit' => $this->faker->randomElement(Product::UNITS),
            'tax_code' => $this->faker->randomElement(['hst13', 'gst', null]),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
