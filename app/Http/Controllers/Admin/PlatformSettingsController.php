<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\UpdatePlatformSettings;
use App\Actions\Sponsorship\PriceSponsorPackage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlatformSettingsRequest;
use App\Http\Requests\Admin\SponsoredPricingRequest;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Comisión de la plataforma, tope de la comisión del organizador y
 * comisión mínima por foto y por paquete (docs/ESPECIFICACION.md §3.1 y §8),
 * y días de retención de los saldos (§3.4).
 */
class PlatformSettingsController extends Controller
{
    public function edit(PriceSponsorPackage $price): Response
    {
        $settings = PlatformSetting::current();

        Gate::authorize('view', $settings);

        return Inertia::render('admin/settings', [
            'settings' => [
                'platformFeeBps' => $settings->platform_fee_bps,
                'maxOrganizerFeeBps' => $settings->max_organizer_fee_bps,
                'minPhotoFee' => $settings->min_photo_fee,
                'minPackageFee' => $settings->min_package_fee,
                'balanceHoldDays' => $settings->balance_hold_days,
                'transferFeeBps' => $settings->transfer_fee_bps,
                'transferFeeCap' => $settings->transfer_fee_cap,
            ],
            // Los paquetes del evento patrocinado (§3.6, 1.28b), con el precio
            // de cada predefinido como lo pagaría el organizador.
            'sponsored' => [
                'photoPrice' => $settings->sponsored_photo_price,
                'minPhotoNet' => $settings->sponsored_min_photo_net,
                'minPhotos' => $settings->sponsored_min_photos,
                'tiers' => array_map(fn (array $tier): array => [
                    'photos' => $tier['photos'],
                    'discountBps' => $tier['discount_bps'],
                    ...array_intersect_key($price->handle($tier['photos'], $settings), array_flip(['amount', 'floored'])),
                ], $settings->sponsoredTiers()),
                'acceptsTransfers' => $settings->sponsored_accepts_transfers,
                'transferInstructions' => $settings->sponsored_transfer_instructions,
            ],
        ]);
    }

    public function updateSponsored(SponsoredPricingRequest $request): RedirectResponse
    {
        PlatformSetting::current()->update($request->values());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sponsored package prices saved.')]);

        return to_route('admin.settings.edit');
    }

    public function update(PlatformSettingsRequest $request, UpdatePlatformSettings $updateSettings): RedirectResponse
    {
        $updateSettings->handle($request->settings());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fees saved.')]);

        return to_route('admin.settings.edit');
    }
}
