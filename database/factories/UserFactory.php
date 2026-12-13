<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Tests mostly need the paid features, so a made-up user's own team starts on the trial. Sign-ups start on the
     * free plan (User::booted); use onFreePlan() for that.
     */
    public function configure(): static
    {
        return $this->afterCreating(fn (User $user) => $user->currentTeam()->first()?->startTrial());
    }

    /** As a new sign-up: the free plan, with the trial still to be offered. */
    public function onFreePlan(): static
    {
        return $this->afterCreating(fn (User $user) => $user->currentTeam()->first()?->forceFill(['trial_ends_at' => null])->save());
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
