<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'gateway' => 'fake',
            'reference' => fn (array $attributes): string => $attributes['order_id'].'-'.Str::lower((string) Str::ulid()),
            'status' => PaymentStatus::Pending,
            'amount' => fn (array $attributes): int => (int) Order::query()->whereKey($attributes['order_id'])->value('subtotal'),
            'expires_at' => now()->addMinutes(30),
        ];
    }

    /**
     * La pasarela ya conoce su transacción.
     */
    public function inProgress(): static
    {
        return $this->state(fn (): array => ['transaction_id' => 'tx-'.Str::random(12)]);
    }
}
