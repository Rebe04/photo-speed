<?php

namespace App\Actions\Legal;

use App\Models\PlatformSetting;

/**
 * Lo que las páginas legales (§6, tarea 1.19) toman del sistema para que el
 * texto diga lo mismo que la plataforma hace: la versión vigente, quién es
 * el responsable de los datos, las comisiones y los plazos.
 */
class GetLegalPageData
{
    /**
     * @return array{
     *     version: string,
     *     appUrl: string,
     *     operator: array{name: string|null, document: string|null, address: string|null, email: string|null, phone: string|null},
     *     fees: array{platformBps: int, maxOrganizerBps: int, minPhotoPrice: int, minPackagePrice: int},
     *     faceDataRetentionDays: int,
     *     photoRetentionYears: int,
     *     sessionHours: int,
     * }
     */
    public function handle(): array
    {
        $settings = PlatformSetting::current();

        /** @var array<string, mixed> $operator */
        $operator = config('photospeed.legal', []);

        return [
            'version' => (string) config('photospeed.terms_version'),
            // El texto sugerido para la inscripción de la carrera cita las direcciones completas.
            'appUrl' => rtrim((string) config('app.url'), '/'),
            'operator' => [
                'name' => $this->filled($operator['name'] ?? null),
                'document' => $this->filled($operator['document'] ?? null),
                'address' => $this->filled($operator['address'] ?? null),
                'email' => $this->filled($operator['email'] ?? null),
                'phone' => $this->filled($operator['phone'] ?? null),
            ],
            'fees' => [
                'platformBps' => $settings->platform_fee_bps,
                'maxOrganizerBps' => $settings->max_organizer_fee_bps,
                'minPhotoPrice' => PlatformSetting::minimumPrice($settings->min_photo_fee, $settings->platform_fee_bps),
                'minPackagePrice' => PlatformSetting::minimumPrice($settings->min_package_fee, $settings->platform_fee_bps),
                // El costo de transferencia de cada liquidación (1.39).
                'transferFeeBps' => $settings->transfer_fee_bps,
                'transferFeeCap' => $settings->transfer_fee_cap,
            ],
            'faceDataRetentionDays' => (int) config('photospeed.face_data_retention_days'),
            'photoRetentionYears' => (int) config('photospeed.photo_retention_years'),
            // La búsqueda por selfie vive en la sesión (1.12b).
            // Hacia arriba, para no prometer menos de lo que dura.
            'sessionHours' => max(1, (int) ceil((int) config('session.lifetime') / 60)),
        ];
    }

    private function filled(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
