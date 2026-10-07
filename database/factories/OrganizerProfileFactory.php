<?php

namespace Database\Factories;

use App\Enums\OrganizerProfileStatus;
use App\Models\OrganizerProfile;
use App\Models\User;
use App\Rules\Nit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrganizerProfile>
 */
class OrganizerProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nit = (string) fake()->numberBetween(800000000, 999999999);

        return [
            'user_id' => User::factory()->withIdentity(),
            'organization_name' => fake()->company(),
            'nit' => $nit.'-'.Nit::checkDigit($nit),
            'status' => OrganizerProfileStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrganizerProfileStatus::Approved,
            'verified_at' => now(),
        ]);
    }

    public function rejected(string $reason = 'No pudimos confirmar el NIT.'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrganizerProfileStatus::Rejected,
            'rejection_reason' => $reason,
        ]);
    }
}
