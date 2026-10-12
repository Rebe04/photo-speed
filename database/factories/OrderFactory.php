<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'buyer_id' => User::factory(),
            'buyer_email' => fn (array $attributes): string => User::query()->whereKey($attributes['buyer_id'])->value('email'),
            // Una orden solo existe en un evento publicado (1.13).
            'event_id' => Event::factory()->published(),
            'status' => OrderStatus::Pending,
            'subtotal' => 45000,
        ];
    }
}
