<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use App\Support\Revenue;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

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

    /**
     * Pagada con la pasarela de prueba (1.14), con la comisión de la tarifa.
     */
    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
            'gateway' => 'fake',
            'gateway_reference' => 'tx-'.Str::uuid(),
            'gateway_fee' => fn (array $attributes): int => Revenue::gatewayFee($attributes['subtotal']),
        ]);
    }
}
