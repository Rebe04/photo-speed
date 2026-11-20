<?php

namespace App\Actions\Sponsorship;

use App\Enums\SponsorPackageStatus;
use App\Models\Event;
use App\Models\PlatformSetting;
use App\Models\SponsorPackage;
use Illuminate\Validation\ValidationException;

/**
 * Props de resources/js/pages/organizer/events/sponsorship.tsx
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28b): el cupo del evento, sus
 * paquetes con su estado, los precios de los paquetes y, si el organizador
 * escribió cuántas fotos quiere, el precio de esas fotos.
 */
class GetEventSponsorship
{
    public function __construct(private readonly PriceSponsorPackage $price) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event, ?int $photos): array
    {
        $settings = PlatformSetting::current();
        $quote = null;
        $quoteError = null;

        if ($photos !== null) {
            try {
                $price = $this->price->handle($photos, $settings);
                $quote = [...$price, 'quote' => PriceSponsorPackage::quote($event, $price)];
            } catch (ValidationException $exception) {
                $quoteError = $exception->validator->errors()->first('photos');
            }
        }

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'usesBibs' => $event->uses_bibs,
                'sponsored' => $event->sponsored,
            ],
            'quota' => [
                'total' => $event->sponsoredPhotosQuota(),
                'used' => $event->sponsoredPhotosUsed(),
            ],
            // Compra en borrador (así activa el modo) o en un evento patrocinado.
            'canBuy' => SponsorPackageGuard::reason($event) === null,
            'cannotBuyReason' => SponsorPackageGuard::reason($event),
            'pricing' => [
                'photoPrice' => $settings->sponsored_photo_price,
                'minPhotos' => $settings->sponsored_min_photos,
                'tiers' => array_map(function (array $tier) use ($event, $settings): array {
                    $price = $this->price->handle($tier['photos'], $settings);

                    return [...$price, 'quote' => PriceSponsorPackage::quote($event, $price)];
                }, $settings->sponsoredTiers()),
                'acceptsTransfers' => $settings->sponsored_accepts_transfers,
                'transferInstructions' => $settings->sponsored_accepts_transfers ? $settings->sponsored_transfer_instructions : null,
            ],
            'quote' => $quote,
            'quoteError' => $quoteError,
            'packages' => $event->sponsorPackages()
                ->with('latestPayment')
                ->whereNot('status', SponsorPackageStatus::Expired)
                ->latest('id')
                ->get()
                ->map(fn (SponsorPackage $package): array => [
                    'id' => $package->id,
                    'photos' => $package->photos,
                    'amount' => $package->amount,
                    'discountBps' => $package->discount_bps,
                    'status' => $package->status->value,
                    'statusLabel' => $package->status->label(),
                    'method' => $package->method->label(),
                    'rejectionReason' => $package->rejection_reason,
                    'createdAt' => $package->created_at?->toIso8601String(),
                    // Pagar otra vez un paquete que quedó sin pagar, si no hay
                    // un pago en proceso en el banco.
                    'canPay' => $package->status === SponsorPackageStatus::AwaitingPayment
                        && ! ($package->latestPayment?->isInProgress() ?? false),
                    'paymentInProgress' => $package->latestPayment?->isInProgress() ?? false,
                ])
                ->all(),
        ];
    }
}
