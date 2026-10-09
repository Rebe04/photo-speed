<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\FacePerson;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Persona de un evento, todavía sin dorsal.
 *
 * @extends Factory<FacePerson>
 */
class FacePersonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
        ];
    }
}
