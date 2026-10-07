<?php

namespace App\Support\Demo;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * Arma las props de cada pantalla de la demo a partir del catálogo y del
 * manifiesto. Si el manifiesto no existe (demo:build sin correr), devuelve
 * `demo: false` y las páginas muestran su estado por defecto.
 */
class DemoData
{
    /** @var array{photos: array<string, array<string, mixed>>, stock: array<string, array<string, mixed>>}|null */
    private ?array $manifest;

    public function __construct()
    {
        $this->manifest = DemoCatalog::manifest();
    }

    public function available(): bool
    {
        return $this->manifest !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function home(): array
    {
        return [
            ...$this->homeContent(),
            'events' => $this->available() ? $this->eventSummaries() : [],
            'stats' => null,
            'photoPrice' => $this->available() ? DemoCatalog::mainEvent()['photoPrice'] : null,
        ];
    }

    /**
     * Fotos del hero, «Así de rápido» e «Instantes». Es también el contenido
     * provisional del inicio real: demo:build lo escribe en public/demo/home.json
     * y PHOTOSPEED_HOME_CONTENT lo apunta (config/photospeed.php).
     *
     * @return array{hero: array<string, mixed>|null, how: array<string, mixed>|null, moments: list<array<string, mixed>>}
     */
    public function homeContent(): array
    {
        if (! $this->available()) {
            return ['hero' => null, 'how' => null, 'moments' => []];
        }

        $hero = $this->photo(DemoCatalog::SECTIONS['hero']);
        $how = $this->photo(DemoCatalog::SECTIONS['how']);
        $main = DemoCatalog::mainEvent();

        return [
            'hero' => [
                'image' => $this->ownPicture($hero, 'clean'),
                'exposure' => self::exposureLine($hero['exif']),
                'focal' => $hero['focal'],
                'caption' => $main['name'].' · '.Carbon::parse($main['date'])->translatedFormat('j \\d\\e F'),
            ],
            'how' => [
                'image' => $this->cropPicture($how, 'bib'),
                'bib' => $how['bibs'][0],
                // Dónde está el dorsal en el recorte: [izquierda, arriba, ancho, alto].
                'bibBox' => DemoCatalog::HOW_BIB_BOX,
            ],
            'moments' => $this->moments(),
        ];
    }

    /**
     * Línea del visor: «f/3.5 · 1/320 s · ISO 500 · 85 mm».
     *
     * @param  array<string, mixed>  $exif
     */
    private static function exposureLine(array $exif): string
    {
        return implode(' · ', array_filter([
            $exif['aperture'] ?? null,
            $exif['shutter'] ?? null,
            isset($exif['iso']) ? 'ISO '.$exif['iso'] : null,
            $exif['focalLength'] ?? null,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function event(): array
    {
        if (! $this->available()) {
            return ['demo' => false];
        }

        $gallery = collect($this->manifest['photos'])
            ->reject(fn (array $photo) => Str::startsWith($photo['id'], ['mmm-612', 'mmm-1534', 'mmm-21k']))
            ->take(9)
            ->map(fn (array $photo) => $this->ownPicture($photo, 'preview'))
            ->values()
            ->all();

        return [
            'demo' => true,
            'event' => $this->mainEvent(),
            'gallery' => $gallery,
            'demoBibs' => DemoCatalog::DEMO_BIBS,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function results(string $bib): array
    {
        if (! $this->available()) {
            return ['demo' => false, 'bib' => $bib];
        }

        $photos = collect($this->manifest['photos'])
            ->filter(fn (array $photo) => in_array($bib, $photo['bibs'], true))
            ->sortBy(fn (array $photo) => $photo['exif']['takenAt'] ?? '')
            ->map(fn (array $photo) => $this->eventPhoto($photo))
            ->values()
            ->all();

        return [
            'demo' => true,
            'event' => $this->mainEvent(),
            'bib' => $bib,
            'photos' => $photos,
            'demoBibs' => DemoCatalog::DEMO_BIBS,
        ];
    }

    /**
     * Cifras de ejemplo del panel del fotógrafo (pesos colombianos enteros).
     *
     * @return array<string, mixed>
     */
    public function photographerDashboard(): array
    {
        $sales = [];

        if ($this->available()) {
            $samples = [
                ['mmm-612-c', 'package', 34960, '2026-10-05T21:14:00'],
                ['mmm-1534-e', 'photo', 9370, '2026-10-05T19:02:00'],
                ['mmm-08', 'photo', 9370, '2026-10-05T12:41:00'],
                ['mmm-12', 'package', 34960, '2026-10-05T09:27:00'],
                ['mmm-14', 'photo', 9370, '2026-10-04T22:55:00'],
            ];

            foreach ($samples as [$id, $type, $net, $at]) {
                $photo = $this->photo($id);
                $sales[] = [
                    'id' => $id,
                    'thumb' => $this->ownPicture($photo, 'thumb'),
                    'bib' => $photo['bibs'][0] ?? null,
                    'type' => $type,
                    'net' => $net,
                    'soldAt' => $at,
                ];
            }
        }

        return [
            'period' => substr(DemoCatalog::mainEvent()['date'], 0, 7),
            'event' => Arr::only(DemoCatalog::mainEvent(), ['slug', 'name', 'date']),
            'balances' => ['pending' => 486_210, 'available' => 1_284_500, 'paid' => 3_920_000],
            'month' => ['sales' => 58, 'net' => 1_284_500, 'photos' => 32],
            'sales' => $sales,
            // El subidor real es por evento; la demo no tiene a dónde enlazar.
            'uploadUrl' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function styleguide(): array
    {
        if (! $this->available()) {
            return ['demo' => false];
        }

        return [
            'demo' => true,
            'photos' => collect(['mmm-612-a', 'mmm-612-c', 'mmm-612-e', 'mmm-612-f'])
                ->map(fn (string $id) => $this->eventPhoto($this->photo($id)))
                ->all(),
            'hero' => $this->ownPicture($this->photo(DemoCatalog::SECTIONS['hero']), 'clean'),
            'bibPhotos' => $this->bibReviewPhotos(),
        ];
    }

    /**
     * Fotos de ejemplo para PhotoBibCard, con la forma de GetBibReview: una
     * con una lectura dudosa, una identificada y una sin dorsal visible.
     *
     * @return list<array<string, mixed>>
     */
    private function bibReviewPhotos(): array
    {
        $reviewer = 'Organizador de prueba';
        $bib = fn (int $id, string $number, string $status, string $source, ?int $confidence, ?array $bbox = null, ?string $reviewedBy = null): array => compact('id', 'number', 'status', 'source', 'confidence', 'bbox', 'reviewedBy');

        $photo = function (string $id, string $name, string $takenAt, array $bibs, bool $withoutBib = false): array {
            $photo = $this->photo($id);

            return [
                'id' => crc32($id),
                'name' => $name,
                'photographer' => DemoCatalog::PHOTOGRAPHER,
                'takenAt' => $takenAt,
                'width' => $photo['width'],
                'height' => $photo['height'],
                'thumbUrl' => $photo['thumb'][360] ?? $photo['preview'][360],
                'zoomUrl' => ($photo['clean'] ?? $photo['preview'])[1440],
                'withoutBib' => $withoutBib,
                'bibs' => $bibs,
            ];
        };

        return [
            $photo(DemoCatalog::SECTIONS['how'], 'DSC04812.JPG', '2026-10-04T07:12:44-05:00', [
                $bib(1, '2381', 'suggested', 'ocr', 7420, DemoCatalog::howBibBoxInPhoto()),
                $bib(2, '23', 'rejected', 'ocr', 6310, null, $reviewer),
            ]),
            $photo('mmm-04', 'DSC04533.JPG', '2026-10-04T06:41:09-05:00', [
                $bib(3, '617', 'confirmed', 'ocr', 9610),
                $bib(4, '575', 'confirmed', 'manual', null, null, $reviewer),
            ]),
            $photo('mmm-21k-a', 'DSC05712.JPG', '2026-10-04T06:58:30-05:00', [], true),
        ];
    }

    /**
     * Usuario de ejemplo para mostrar el panel del fotógrafo sin iniciar sesión.
     *
     * @return array<string, mixed>
     */
    public static function demoAuth(): array
    {
        return [
            'user' => [
                'id' => 0,
                'name' => DemoCatalog::PHOTOGRAPHER,
                'email' => 'esteban@photospeed.test',
                'email_verified_at' => '2026-10-01T00:00:00Z',
                'created_at' => '2026-10-01T00:00:00Z',
                'updated_at' => '2026-10-01T00:00:00Z',
            ],
            'roles' => ['athlete', 'photographer'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mainEvent(): array
    {
        $cover = $this->photo(DemoCatalog::SECTIONS['cover']);

        return [
            ...DemoCatalog::mainEvent(),
            'photoCount' => count($this->manifest['photos'] ?? []),
            'cover' => $this->ownPicture($cover, 'clean'),
            'coverFocal' => $cover['focal'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventSummaries(): array
    {
        $main = $this->mainEvent();

        $events = [[
            ...Arr::only($main, ['slug', 'name', 'sport', 'date', 'city', 'photoCount']),
            'url' => route('styleguide.event', $main['slug']),
            'cover' => $main['cover'],
            'focal' => $main['coverFocal'],
            'available' => true,
        ]];

        foreach (DemoCatalog::otherEvents() as $event) {
            $stock = $this->manifest['stock'][$event['stock']] ?? null;

            $events[] = [
                ...Arr::except($event, 'stock'),
                'url' => null,
                'cover' => $stock ? $this->stockPicture($stock) : null,
                'focal' => [0.5, 0.45],
                'available' => false,
            ];
        }

        return $events;
    }

    /**
     * «Instantes»: las seis fotos aprobadas, intercaladas con el stock.
     *
     * @return list<array<string, mixed>>
     */
    private function moments(): array
    {
        $own = [];

        foreach (DemoCatalog::SECTIONS['moments'] as $id) {
            $photo = $this->photo($id);
            $own[] = isset($photo['crops']['detail'])
                ? $this->cropPicture($photo, 'detail')
                : $this->ownPicture($photo, 'clean');
        }

        $stock = array_map(fn (array $item) => $this->stockPicture($item), array_values($this->manifest['stock']));
        $moments = [];

        foreach ($own as $index => $picture) {
            $moments[] = $picture;

            if (isset($stock[$index])) {
                $moments[] = $stock[$index];
            }
        }

        return $moments;
    }

    /**
     * @param  array<string, mixed>  $photo
     * @return array<string, mixed>
     */
    private function eventPhoto(array $photo): array
    {
        return [
            'id' => $photo['id'],
            'alt' => $photo['alt'],
            'bibs' => $photo['bibs'],
            'exif' => $photo['exif'],
            'image' => $this->ownPicture($photo, 'preview'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function photo(string $id): array
    {
        return $this->manifest['photos'][$id] ?? abort(500, "La demo no tiene la foto {$id}. Ejecuta php artisan demo:build.");
    }

    /**
     * @param  array<string, mixed>  $photo
     * @return array<string, mixed>
     */
    private function ownPicture(array $photo, string $variant): array
    {
        /** @var array<int|string, string> $sources */
        $sources = $photo[$variant] ?? $photo['preview'];

        return $this->picture($sources, $photo['width'], $photo['height'], $photo['alt'], [
            'author' => DemoCatalog::PHOTOGRAPHER,
        ]);
    }

    /**
     * @param  array<string, mixed>  $photo
     * @return array<string, mixed>
     */
    private function cropPicture(array $photo, string $name): array
    {
        $crop = $photo['crops'][$name];

        return $this->picture($crop['src'], $crop['width'], $crop['height'], $photo['alt'], [
            'author' => DemoCatalog::PHOTOGRAPHER,
        ]);
    }

    /**
     * Foto de Unsplash con srcset sobre su CDN (imgix): ancho, calidad y formato.
     *
     * @param  array<string, mixed>  $stock
     * @return array<string, mixed>
     */
    private function stockPicture(array $stock): array
    {
        $sources = [];

        foreach ([360, 540, 720, 1080, 1440] as $width) {
            $sources[$width] = $stock['raw'].'&w='.$width.'&q=80&fm=webp';
        }

        return [
            ...$this->picture($sources, $stock['width'], $stock['height'], $stock['alt'], [
                'author' => $stock['author'],
                'authorUrl' => $stock['authorUrl'],
                'platform' => 'Unsplash',
                'platformUrl' => $stock['unsplashUrl'],
            ]),
            'sport' => $stock['sport'],
        ];
    }

    /**
     * @param  array<int|string, string>  $sources  [ancho => url]
     * @param  array<string, string>  $credit
     * @return array<string, mixed>
     */
    private function picture(array $sources, int $width, int $height, string $alt, array $credit): array
    {
        if ($sources === []) {
            throw new LogicException("La foto «{$alt}» no tiene derivados. Ejecuta php artisan demo:build --fresh.");
        }

        ksort($sources);
        $widths = array_map('intval', array_keys($sources));
        $fallback = $sources[1080] ?? $sources['1080'] ?? end($sources);

        return [
            'src' => $fallback,
            'srcSet' => collect($sources)->map(fn (string $url, int|string $w) => "{$url} {$w}w")->implode(', '),
            'width' => $width,
            'height' => $height,
            'maxWidth' => max($widths),
            'alt' => $alt,
            'credit' => $credit,
        ];
    }
}
