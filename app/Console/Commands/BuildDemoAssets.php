<?php

namespace App\Console\Commands;

use App\Support\Demo\DemoCatalog;
use App\Support\Demo\DemoData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Imagick;
use Intervention\Image\Alignment;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Interfaces\ImageManagerInterface;

#[Signature('demo:build {--fresh : Regenera todos los derivados} {--refresh-stock : Vuelve a consultar Unsplash}')]
#[Description('Genera las imágenes y el manifiesto de la demo (solo en local)')]
class BuildDemoAssets extends Command
{
    private const ORIGINALS = 'demo/originales';

    private const BUILD = 'demo/build';

    private const STOCK_CACHE = 'demo/stock.json';

    /** Calidad WebP: la nitidez es el producto, así que no se comprime de más. */
    private const QUALITY_LARGE = 86;

    private const QUALITY_SMALL = 80;

    private ImageManagerInterface $images;

    private ImageInterface $watermark;

    public function handle(): int
    {
        if (! app()->isLocal()) {
            $this->components->error('La demo solo se genera en el entorno local.');

            return self::FAILURE;
        }

        $this->images = ImageManager::usingDriver(Driver::class);
        $this->watermark = $this->images->decodePath(resource_path('brand/watermark-2x3.png'));

        File::ensureDirectoryExists(public_path(self::BUILD));

        $photos = [];

        foreach (DemoCatalog::photos() as $id => $definition) {
            $source = public_path(self::ORIGINALS.'/'.$definition['file']);

            if (! File::exists($source)) {
                $this->components->warn("Falta el original {$definition['file']}; se omite {$id}.");

                continue;
            }

            $this->components->task($id, function () use ($id, $definition, $source, &$photos) {
                $photos[$id] = $this->buildPhoto($id, $definition, $source);
            });
        }

        $stock = $this->resolveStock();

        File::put(public_path(DemoCatalog::MANIFEST_PATH), json_encode([
            'generatedAt' => now()->toIso8601String(),
            'photos' => $photos,
            'stock' => $stock,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        File::put(public_path('demo/README.md'), $this->readme($photos, $stock));

        // Contenido provisional del inicio real (PHOTOSPEED_HOME_CONTENT=demo/home.json).
        File::put(public_path(DemoCatalog::HOME_CONTENT_PATH), json_encode(
            (new DemoData)->homeContent(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));

        $this->components->info(count($photos).' fotos y '.count($stock).' fotos de stock listas en public/demo.');

        return self::SUCCESS;
    }

    /**
     * @param  array{file: string, bibs: list<string>, focal: array{float, float}, alt: string, clean?: bool, crops?: array<string, array{int, int, int, int}>}  $definition
     * @return array<string, mixed>
     */
    private function buildPhoto(string $id, array $definition, string $source): array
    {
        $original = $this->images->decodePath($source);

        $entry = [
            'id' => $id,
            'width' => $original->width(),
            'height' => $original->height(),
            'alt' => $definition['alt'],
            'bibs' => $definition['bibs'],
            'focal' => $definition['focal'],
            'exif' => $this->exif($source),
            'preview' => $this->derivatives($original, "{$id}-wm", DemoCatalog::PREVIEW_WIDTHS, watermark: true),
            // Miniatura sin marca de agua: es lo que ve el fotógrafo en su panel.
            'thumb' => $this->derivatives($original, "{$id}-thumb", [360]),
            'clean' => null,
            'crops' => [],
        ];

        if ($definition['clean'] ?? false) {
            $entry['clean'] = $this->derivatives($original, $id, DemoCatalog::CLEAN_WIDTHS);
        }

        foreach ($definition['crops'] ?? [] as $name => [$top, $right, $bottom, $left]) {
            $width = (int) round($original->width() * (100 - $left - $right) / 100);
            $height = (int) round($original->height() * (100 - $top - $bottom) / 100);
            $x = (int) round($original->width() * $left / 100);
            $y = (int) round($original->height() * $top / 100);

            $cropped = (clone $original)->crop($width, $height, $x, $y);

            $entry['crops'][$name] = [
                'width' => $width,
                'height' => $height,
                'src' => $this->derivatives($cropped, "{$id}-{$name}", DemoCatalog::CROP_WIDTHS),
            ];
        }

        return $entry;
    }

    /**
     * Genera un WebP por ancho y devuelve [ancho => url].
     *
     * @param  list<int>  $widths
     * @return array<int, string>
     */
    private function derivatives(ImageInterface $source, string $name, array $widths, bool $watermark = false): array
    {
        $urls = [];

        foreach ($widths as $width) {
            if ($width > $source->width()) {
                continue;
            }

            $file = self::BUILD."/{$name}-{$width}.webp";
            $urls[$width] = '/'.$file;

            if (! $this->option('fresh') && File::exists(public_path($file))) {
                continue;
            }

            $image = (clone $source)->scale(width: $width);

            // Un enfoque leve compensa la suavidad que deja la reducción.
            if ($width <= 1080) {
                $image->sharpen(3);
            }

            if ($watermark) {
                $image->insert(
                    (clone $this->watermark)->cover($image->width(), $image->height()),
                    alignment: Alignment::CENTER,
                    transparency: 0.38,
                );
            }

            $this->stripMetadataKeepingProfile($image);

            $image->encode(new WebpEncoder(
                quality: $width >= 1080 ? self::QUALITY_LARGE : self::QUALITY_SMALL,
                strip: false,
            ))->save(public_path($file));
        }

        return $urls;
    }

    /**
     * Quita EXIF y XMP de los derivados públicos, pero conserva el perfil ICC
     * (sRGB) para que los colores no se laven.
     */
    private function stripMetadataKeepingProfile(ImageInterface $image): void
    {
        $native = $image->core()->native();

        if (! $native instanceof Imagick) {
            return;
        }

        $profiles = $native->getImageProfiles('icc', true);
        $native->stripImage();

        if (isset($profiles['icc'])) {
            $native->profileImage('icc', $profiles['icc']);
        }
    }

    /**
     * Datos de exposición para la línea del visor.
     *
     * @return array<string, string|int|null>
     */
    private function exif(string $path): array
    {
        $exif = @exif_read_data($path) ?: [];

        $fraction = static function (mixed $value): ?float {
            if (! is_string($value) || ! str_contains($value, '/')) {
                return is_numeric($value) ? (float) $value : null;
            }

            [$numerator, $denominator] = array_map('floatval', explode('/', $value, 2));

            return $denominator > 0 ? $numerator / $denominator : null;
        };

        $aperture = $fraction($exif['FNumber'] ?? null);
        $exposure = $fraction($exif['ExposureTime'] ?? null);
        $focalLength = $fraction($exif['FocalLength'] ?? null);
        $make = isset($exif['Make']) ? ucfirst(strtolower(trim((string) $exif['Make']))) : null;
        $takenAt = isset($exif['DateTimeOriginal'])
            ? preg_replace('/^(\d{4}):(\d{2}):(\d{2}) /', '$1-$2-$3T', (string) $exif['DateTimeOriginal'])
            : null;

        return [
            'aperture' => $aperture !== null ? 'f/'.rtrim(rtrim(number_format($aperture, 1, '.', ''), '0'), '.') : null,
            'shutter' => match (true) {
                $exposure === null => null,
                $exposure < 1 => '1/'.round(1 / $exposure).' s',
                default => rtrim(rtrim(number_format($exposure, 1, ',', ''), '0'), ',').' s',
            },
            'iso' => isset($exif['ISOSpeedRatings']) ? (int) (is_array($exif['ISOSpeedRatings']) ? $exif['ISOSpeedRatings'][0] : $exif['ISOSpeedRatings']) : null,
            'focalLength' => $focalLength !== null ? round($focalLength).' mm' : null,
            'camera' => trim(($make ?? '').' '.($exif['Model'] ?? '')) ?: null,
            'lens' => isset($exif['UndefinedTag:0xA434']) ? trim((string) $exif['UndefinedTag:0xA434']) : null,
            // La cámara guarda la hora local (America/Bogota) sin zona.
            'takenAt' => $takenAt,
        ];
    }

    /**
     * Metadatos de Unsplash. Se consultan una vez y se guardan en caché; al
     * consultarlas se registra la descarga, como piden las condiciones de la API.
     *
     * @return array<string, array<string, mixed>>
     */
    private function resolveStock(): array
    {
        $cachePath = public_path(self::STOCK_CACHE);
        $cache = File::exists($cachePath) ? json_decode(File::get($cachePath), true) : [];
        $key = config('services.unsplash.access_key');
        $utm = 'utm_source='.config('services.unsplash.app_name').'&utm_medium=referral';
        $stock = [];

        foreach (DemoCatalog::stock() as $id => $definition) {
            if (! $this->option('refresh-stock') && isset($cache[$id])) {
                $stock[$id] = [...$cache[$id], ...$definition];

                continue;
            }

            if (! $key) {
                $this->components->warn("Sin UNSPLASH_ACCESS_KEY; se omite la foto de stock {$id}.");

                continue;
            }

            $client = Http::withHeaders(['Authorization' => "Client-ID {$key}", 'Accept-Version' => 'v1'])->timeout(20);
            $response = $client->get("https://api.unsplash.com/photos/{$id}");

            if ($response->failed()) {
                $this->components->warn("Unsplash respondió {$response->status()} para {$id}.");

                continue;
            }

            $photo = $response->json();
            $client->get($photo['links']['download_location']);

            $stock[$id] = [
                'id' => $id,
                ...$definition,
                'width' => $photo['width'],
                'height' => $photo['height'],
                'color' => $photo['color'],
                'raw' => $photo['urls']['raw'],
                'author' => $photo['user']['name'],
                'authorUrl' => $photo['user']['links']['html'].'?'.$utm,
                'photoUrl' => $photo['links']['html'].'?'.$utm,
                'unsplashUrl' => 'https://unsplash.com/?'.$utm,
            ];
        }

        File::put($cachePath, json_encode($stock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $stock;
    }

    /**
     * @param  array<string, array<string, mixed>>  $photos
     * @param  array<string, array<string, mixed>>  $stock
     */
    private function readme(array $photos, array $stock): string
    {
        $lines = [
            '# Fotos de la demo',
            '',
            'Esta carpeta no se versiona. Se regenera con `php artisan demo:build` a partir de `originales/`.',
            '',
            '## Fotos propias',
            '',
            '- Autor: '.DemoCatalog::PHOTOGRAPHER.' (todos los derechos reservados; uso exclusivo para la demo de PhotoSpeed).',
            '- Evento: Media Maratón del Meta, domingo 4 de octubre de 2026.',
            '- Cámara: Sony ZV-E10 con Viltrox 85 mm f/2.',
            '- Crédito visible en la interfaz: «Foto: '.DemoCatalog::PHOTOGRAPHER.'».',
            '- Archivos: '.count($photos).' (ver `manifest.json`).',
            '',
            '## Fotos de stock (Unsplash)',
            '',
            'Se enlazan directamente desde images.unsplash.com (hotlinking) y se registra la descarga en la API, como piden las [condiciones de la API de Unsplash](https://help.unsplash.com/en/articles/2511245-unsplash-api-guidelines). La interfaz muestra «Foto: Autor en Unsplash» con enlace al autor y a Unsplash.',
            '',
            '| Deporte | Autor | Foto | Fuente |',
            '| --- | --- | --- | --- |',
        ];

        foreach ($stock as $photo) {
            $lines[] = "| {$photo['sport']} | [{$photo['author']}]({$photo['authorUrl']}) | [{$photo['id']}]({$photo['photoUrl']}) | Unsplash (licencia de Unsplash) |";
        }

        return implode("\n", $lines)."\n";
    }
}
