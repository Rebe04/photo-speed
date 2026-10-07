<?php

namespace App\Actions\Admin;

use App\Models\PlatformSetting;

/**
 * Cambia las comisiones globales. Aplica a los borradores y a los eventos
 * nuevos: los publicados conservan la comisión de la plataforma que
 * quedó fija al publicar y la del organizador que ya tenían.
 */
class UpdatePlatformSettings
{
    /**
     * @param  array{platform_fee_bps: int, max_organizer_fee_bps: int}  $data
     */
    public function handle(array $data): PlatformSetting
    {
        $settings = PlatformSetting::current();
        $settings->update($data);

        return $settings;
    }
}
