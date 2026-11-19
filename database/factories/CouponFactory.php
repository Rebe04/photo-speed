<?php

namespace Database\Factories;

use App\Enums\CouponDiscountType;
use App\Enums\CouponFunding;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Por defecto, un 10 % de la plataforma para todos los eventos, sin fechas,
 * sin límite total y 1 uso por cuenta.
 *
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Str::upper(Str::random(8)),
            'funding' => CouponFunding::Platform,
            'discount_type' => CouponDiscountType::Percent,
            'percent_bps' => 1000,
            'amount' => null,
            'max_uses_per_buyer' => 1,
            'created_by' => User::factory(),
        ];
    }

    /**
     * El compartido especial (§3.5): todos ponen en proporción.
     */
    public function shared(int $percentBps = 500): static
    {
        return $this->state(fn (): array => [
            'funding' => CouponFunding::Shared,
            'discount_type' => CouponDiscountType::Percent,
            'percent_bps' => $percentBps,
            'amount' => null,
        ]);
    }

    /**
     * El del organizador (1.27b): lo pone él solo. Va con un evento (`for`).
     */
    public function organizer(int $percentBps = 500): static
    {
        return $this->percent($percentBps)->state(fn (): array => ['funding' => CouponFunding::Organizer]);
    }

    /**
     * El compartido del evento (1.27b): el organizador y los fotógrafos en
     * proporción. Va con un evento (`for`).
     */
    public function eventShared(int $percentBps = 500): static
    {
        return $this->percent($percentBps)->state(fn (): array => ['funding' => CouponFunding::EventShared]);
    }

    public function percent(int $bps): static
    {
        return $this->state(fn (): array => [
            'discount_type' => CouponDiscountType::Percent,
            'percent_bps' => $bps,
            'amount' => null,
        ]);
    }

    public function fixed(int $amount): static
    {
        return $this->state(fn (): array => [
            'discount_type' => CouponDiscountType::Fixed,
            'percent_bps' => null,
            'amount' => $amount,
        ]);
    }

    /**
     * Gratis: el 100 % de la plataforma.
     */
    public function free(): static
    {
        return $this->percent(10_000);
    }
}
