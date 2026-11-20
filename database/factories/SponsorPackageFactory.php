<?php

namespace Database\Factories;

use App\Enums\ManualPaymentMethod;
use App\Models\Event;
use App\Models\SponsorPackage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SponsorPackage>
 */
class SponsorPackageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory()->published()->state(['sponsored' => true]),
            'photos' => 100,
            'amount' => 100 * 1500,
            'method' => ManualPaymentMethod::Transfer,
            'reference' => null,
            'created_by' => User::factory(),
        ];
    }
}
