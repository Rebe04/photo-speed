<?php

namespace App\Actions\Sponsorship;

use App\Actions\Payments\SyncPayment;
use App\Enums\PaymentStatus;
use App\Enums\SponsorPackageStatus;
use App\Models\Event;
use App\Models\SponsorPackage;
use App\Payments\PaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Un intento nuevo de pagar en línea un paquete de fotos del evento
 * patrocinado (docs/ESPECIFICACION.md §3.6, tarea 1.28b), por el precio con
 * que se cotizó, como el «Pagar» de una orden (StartPayment). Devuelve la
 * página de la pasarela.
 */
class StartSponsorPackagePayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly SyncPayment $sync,
    ) {}

    /**
     * @throws ValidationException si el paquete ya no se puede pagar, o si
     *                             hay un pago suyo en proceso en la pasarela.
     */
    public function handle(SponsorPackage $package): string
    {
        // El último intento puede estar en la pasarela sin que lo sepamos.
        $last = $package->latestPayment()->first();

        if ($last?->status === PaymentStatus::Pending && $last->transaction_id === null) {
            $this->sync->handle($last);
        }

        $payment = DB::transaction(function () use ($package) {
            Event::query()->whereKey($package->event_id)->lockForUpdate()->firstOrFail();
            $package = SponsorPackage::query()->whereKey($package->id)->lockForUpdate()->firstOrFail();

            if ($package->status !== SponsorPackageStatus::AwaitingPayment || $package->payments()->where('status', PaymentStatus::Approved)->exists()) {
                throw ValidationException::withMessages(['payment' => __('This package can no longer be paid.')]);
            }

            $reason = SponsorPackageGuard::reason($package->event);

            if ($reason !== null) {
                throw ValidationException::withMessages(['payment' => $reason]);
            }

            // Pagar otra vez mientras el banco aprueba el primero cobraría dos veces.
            if ($package->latestPayment()->first()?->isInProgress()) {
                throw ValidationException::withMessages(['payment' => __('Your payment is still being processed.')]);
            }

            return $package->payments()->create([
                'gateway' => $this->gateway->name(),
                'reference' => 'p'.$package->id.'-'.Str::lower((string) Str::ulid()),
                'status' => PaymentStatus::Pending,
                'amount' => $package->amount,
                'expires_at' => now()->addMinutes((int) config('photospeed.checkout_minutes')),
            ]);
        });

        return $this->gateway->createCheckout($payment);
    }
}
