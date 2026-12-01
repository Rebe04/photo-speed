<?php

namespace App\Actions\Admin;

use App\Models\PlatformSetting;

/**
 * Cambia las comisiones globales. Aplica a los borradores y a los eventos
 * nuevos: los publicados conservan la comisión de la plataforma que
 * quedó fija al publicar, la del organizador que ya tenían y sus precios,
 * aunque queden por debajo del precio mínimo nuevo (§3.1). Los días de
 * retención aplican a las ventas nuevas: cada parte ya guardó su fecha
 * (`ledger_entries.available_at`, §3.4). El costo de transferencia aplica a
 * las liquidaciones que se preparen desde ahí: cada borrador ya guardó el
 * suyo (`payouts.transfer_fee`, 1.39).
 */
class UpdatePlatformSettings
{
    /**
     * @param  array{platform_fee_bps: int, max_organizer_fee_bps: int, min_photo_fee: int, min_package_fee: int, balance_hold_days: int, transfer_fee_bps: int, transfer_fee_cap: int}  $data
     */
    public function handle(array $data): PlatformSetting
    {
        $settings = PlatformSetting::current();
        $settings->update($data);

        return $settings;
    }
}
