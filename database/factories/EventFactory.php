<?php

namespace Database\Factories;

use App\Enums\CoverStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventRule;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Carrera '.fake()->unique()->city();
        $date = fake()->dateTimeBetween('+1 week', '+3 months');

        return [
            'organizer_id' => User::factory()->afterCreating(fn (User $user) => $user->assignRole(Role::Organizer)),
            'name' => $name,
            'slug' => Str::slug($name).'-'.$date->format('Y').'-'.Str::lower(Str::random(4)),
            'sport_id' => Sport::factory(),
            'event_date' => $date->format('Y-m-d'),
            'start_time' => '06:00:00',
            'city' => fake()->city(),
            'venue' => 'Parque '.fake()->lastName(),
            'status' => EventStatus::Draft,
            'has_minors' => false,
            'uses_bibs' => true,
        ];
    }

    /**
     * Sin dorsales: el competidor busca sus fotos con un selfie (1.23).
     */
    public function withoutBibs(): static
    {
        return $this->state(fn (): array => ['uses_bibs' => false]);
    }

    /**
     * Con la portada ya procesada (sus versiones no existen en el disco).
     */
    public function withCover(): static
    {
        return $this->state(fn (): array => [
            'cover_path' => 'events/0/cover/'.Str::lower(Str::random(12)),
            'cover_width' => 1600,
            'cover_height' => 1067,
            'cover_credit' => fake()->name(),
            'cover_status' => CoverStatus::Ready,
        ]);
    }

    /**
     * Con las reglas guardadas (EventRuleFactory).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function withRules(array $attributes = []): static
    {
        return $this->has(EventRule::factory()->state($attributes), 'rules');
    }

    /**
     * Publicado, con portada y reglas.
     *
     * @param  array<string, mixed>  $rules
     */
    public function published(array $rules = []): static
    {
        return $this->withCover()->withRules($rules)->state(fn (): array => [
            'status' => EventStatus::Published,
            'published_at' => now(),
        ]);
    }
}
