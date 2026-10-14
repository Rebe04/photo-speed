<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\UpdatePlatformSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlatformSettingsRequest;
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
    public function edit(): Response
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
            ],
        ]);
    }

    public function update(PlatformSettingsRequest $request, UpdatePlatformSettings $updateSettings): RedirectResponse
    {
        $updateSettings->handle($request->settings());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fees saved.')]);

        return to_route('admin.settings.edit');
    }
}
