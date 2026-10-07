<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Datos de exposición de una foto, leídos de su EXIF. Alimentan la línea del
 * visor (docs/BRAND.md §8: nunca se inventan) y el descarte de duplicados de
 * ProcessPhotoJob, que compara el instante de toma.
 */
class PhotoExif
{
    /**
     * La forma coincide con el tipo Exif de React (resources/js/types/media.ts),
     * más `subsec`: las fracciones de segundo de la toma, que distinguen dos
     * cuadros de una ráfaga.
     *
     * @return array{aperture: string|null, shutter: string|null, iso: int|null, focalLength: string|null, camera: string|null, lens: string|null, takenAt: string|null, subsec: string|null}
     */
    public static function read(string $path): array
    {
        $exif = @exif_read_data($path) ?: [];

        $aperture = self::fraction($exif['FNumber'] ?? null);
        $exposure = self::fraction($exif['ExposureTime'] ?? null);
        $focalLength = self::fraction($exif['FocalLength'] ?? null);
        $make = isset($exif['Make']) ? ucfirst(strtolower(trim((string) $exif['Make']))) : null;
        $iso = $exif['ISOSpeedRatings'] ?? null;
        $subsec = trim((string) ($exif['SubSecTimeOriginal'] ?? ''));

        return [
            'aperture' => $aperture !== null ? 'f/'.rtrim(rtrim(number_format($aperture, 1, '.', ''), '0'), '.') : null,
            'shutter' => match (true) {
                $exposure === null || $exposure <= 0 => null,
                $exposure < 1 => '1/'.round(1 / $exposure).' s',
                default => rtrim(rtrim(number_format($exposure, 1, ',', ''), '0'), ',').' s',
            },
            'iso' => $iso !== null ? (int) (is_array($iso) ? $iso[0] : $iso) : null,
            'focalLength' => $focalLength !== null ? round($focalLength).' mm' : null,
            'camera' => trim(($make ?? '').' '.trim((string) ($exif['Model'] ?? ''))) ?: null,
            'lens' => isset($exif['UndefinedTag:0xA434']) ? (trim((string) $exif['UndefinedTag:0xA434']) ?: null) : null,
            // La cámara guarda la hora local (America/Bogota) sin zona.
            'takenAt' => self::takenAt($exif['DateTimeOriginal'] ?? null)?->format('Y-m-d\TH:i:s'),
            'subsec' => $subsec !== '' ? $subsec : null,
        ];
    }

    /**
     * Instante de toma en hora de Colombia, o null si la cámara no lo guardó
     * (o guardó ceros, como hacen algunas sin reloj configurado).
     */
    private static function takenAt(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})/', $value, $parts) !== 1 || $parts[1] === '0000') {
            return null;
        }

        try {
            return CarbonImmutable::create(
                (int) $parts[1], (int) $parts[2], (int) $parts[3],
                (int) $parts[4], (int) $parts[5], (int) $parts[6],
                config('app.timezone'),
            ) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function fraction(mixed $value): ?float
    {
        if (! is_string($value) || ! str_contains($value, '/')) {
            return is_numeric($value) ? (float) $value : null;
        }

        [$numerator, $denominator] = array_map('floatval', explode('/', $value, 2));

        return $denominator > 0 ? $numerator / $denominator : null;
    }
}
