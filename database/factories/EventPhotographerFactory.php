<?php

namespace Database\Factories;

use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventPhotographer>
 */
class EventPhotographerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory()->published(),
            'user_id' => fn (): int => PhotographerProfile::factory()->verified()->create()->user->assignRole([Role::Athlete, Role::Photographer])->id,
            'status' => EnrollmentStatus::Approved,
            'decided_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['status' => EnrollmentStatus::Pending, 'decided_at' => null]);
    }

    public function rejected(?string $reason = null): static
    {
        return $this->state(fn (): array => ['status' => EnrollmentStatus::Rejected, 'rejection_reason' => $reason]);
    }

    /**
     * De este fotógrafo.
     */
    public function by(User $photographer): static
    {
        return $this->state(fn (): array => ['user_id' => $photographer->id]);
    }
}
