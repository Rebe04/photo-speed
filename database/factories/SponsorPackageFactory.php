<?php

namespace Database\Factories;

use App\Enums\SponsorPackageSource;
use App\Enums\SponsorPackageStatus;
use App\Enums\SponsorPaymentMethod;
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
            'method' => SponsorPaymentMethod::Transfer,
            'reference' => null,
            'status' => SponsorPackageStatus::Approved,
            'source' => SponsorPackageSource::Admin,
            'approved_at' => now(),
            'created_by' => User::factory(),
        ];
    }

    /**
     * Lo pidió el organizador en línea y todavía no paga (1.28b).
     */
    public function awaitingPayment(): static
    {
        return $this->state(fn (): array => [
            'method' => SponsorPaymentMethod::Online,
            'status' => SponsorPackageStatus::AwaitingPayment,
            'source' => SponsorPackageSource::Online,
            'approved_at' => null,
        ]);
    }

    /**
     * Subió el comprobante de la transferencia (1.28b).
     */
    public function inReview(): static
    {
        return $this->state(fn (): array => [
            'method' => SponsorPaymentMethod::Transfer,
            'status' => SponsorPackageStatus::InReview,
            'source' => SponsorPackageSource::Transfer,
            'receipt_path' => 'sponsor-receipts/1/receipt.pdf',
            'approved_at' => null,
        ]);
    }
}
