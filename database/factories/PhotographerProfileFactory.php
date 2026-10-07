<?php

namespace Database\Factories;

use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PhotographerProfile>
 */
class PhotographerProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->withIdentity(),
            'display_name' => fake()->name(),
            'bio' => null,
            'instagram' => null,
            'city' => fake()->randomElement(['Medellín', 'Bogotá', 'Cali', 'Pereira']),
        ];
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes) => [
            'verified_at' => now(),
        ]);
    }
}
