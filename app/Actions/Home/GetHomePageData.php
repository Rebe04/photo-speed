<?php

namespace App\Actions\Home;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * Props de la página de inicio (resources/js/pages/welcome.tsx).
 *
 * - Eventos y contador: leen de fuentes que hoy están vacías; se llenan con
 *   los eventos publicados (tareas 1.4 y 1.12). Nunca con datos de ejemplo.
 * - Hero, «Así de rápido» e «Instantes»: salen del archivo de contenido de
 *   config/photospeed.php (PHOTOSPEED_HOME_CONTENT), provisional hasta el
 *   gestor de contenidos. Una sección que falta o viene incompleta usa su
 *   respaldo del repositorio; un archivo dañado nunca rompe la página.
 */
class GetHomePageData
{
    /**
     * @return array{
     *     hero: array{image: array<string, mixed>, exposure: ?string, focal: list<float>, caption: ?string}|null,
     *     events: list<array<string, mixed>>,
     *     how: array{image: array<string, mixed>, bib: string, bibBox: list<float>|null}|null,
     *     moments: list<array<string, mixed>>,
     *     stats: array{photos: int, events: int}|null,
     *     photoPrice: int|null,
     * }
     */
    public function handle(): array
    {
        $content = $this->content();

        return [
            'hero' => $this->hero($content['hero'] ?? null),
            'events' => $this->recentEvents(),
            'how' => $this->how($content['how'] ?? null),
            'moments' => $this->moments($content['moments'] ?? null),
            'stats' => $this->stats(),
            'photoPrice' => null,
        ];
    }

    /**
     * @return array<mixed>
     */
    private function content(): array
    {
        $path = config('photospeed.home_content');

        if (! is_string($path) || $path === '') {
            return [];
        }

        $file = str_starts_with($path, '/') ? $path : public_path($path);

        if (! File::exists($file)) {
            Log::warning("No existe el contenido del inicio: {$file}");

            return [];
        }

        try {
            $content = json_decode(File::get($file), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            Log::warning("El contenido del inicio no es JSON válido: {$exception->getMessage()}");

            return [];
        }

        return is_array($content) ? $content : [];
    }

    /**
     * @return array{image: array<string, mixed>, exposure: ?string, focal: list<float>, caption: ?string}|null
     */
    private function hero(mixed $hero): ?array
    {
        if (! is_array($hero) || ($image = $this->picture($hero['image'] ?? null)) === null) {
            return null;
        }

        return [
            'image' => $image,
            'exposure' => $this->optionalString($hero['exposure'] ?? null),
            'focal' => $this->fractions($hero['focal'] ?? null, 2) ?? [0.5, 0.5],
            'caption' => $this->optionalString($hero['caption'] ?? null),
        ];
    }

    /**
     * @return array{image: array<string, mixed>, bib: string, bibBox: list<float>|null}|null
     */
    private function how(mixed $how): ?array
    {
        if (! is_array($how)
            || ($image = $this->picture($how['image'] ?? null)) === null
            || ($bib = $this->optionalString($how['bib'] ?? null)) === null) {
            return null;
        }

        return [
            'image' => $image,
            'bib' => $bib,
            'bibBox' => $this->fractions($how['bibBox'] ?? null, 4),
        ];
    }

    /**
     * Fotos de «Instantes». Las que vienen incompletas se descartan.
     *
     * @return list<array<string, mixed>>
     */
    private function moments(mixed $moments): array
    {
        if (! is_array($moments)) {
            return [];
        }

        return array_values(array_filter(array_map($this->picture(...), $moments)));
    }

    /**
     * Foto con el crédito obligatorio (docs/BRAND.md §8). Sin src, alt,
     * proporción o autor, no se muestra.
     *
     * @return array<string, mixed>|null
     */
    private function picture(mixed $picture): ?array
    {
        if (! is_array($picture)) {
            return null;
        }

        $src = $this->optionalString($picture['src'] ?? null);
        $alt = $this->optionalString($picture['alt'] ?? null);
        $width = $picture['width'] ?? null;
        $height = $picture['height'] ?? null;
        $credit = $picture['credit'] ?? null;

        if ($src === null || $alt === null
            || ! is_int($width) || $width <= 0
            || ! is_int($height) || $height <= 0
            || ! is_array($credit) || $this->optionalString($credit['author'] ?? null) === null) {
            return null;
        }

        return [
            ...$picture,
            'srcSet' => $this->optionalString($picture['srcSet'] ?? null) ?? "{$src} {$width}w",
            'maxWidth' => is_int($picture['maxWidth'] ?? null) ? $picture['maxWidth'] : $width,
        ];
    }

    private function optionalString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * Lista de `$count` fracciones entre 0 y 1 (punto focal, recuadro del dorsal).
     *
     * @return list<float>|null
     */
    private function fractions(mixed $value, int $count): ?array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) !== $count) {
            return null;
        }

        $fractions = [];

        foreach ($value as $number) {
            if ((! is_int($number) && ! is_float($number)) || $number < 0 || $number > 1) {
                return null;
            }

            $fractions[] = (float) $number;
        }

        return $fractions;
    }

    /**
     * Eventos publicados más recientes de todos los deportes.
     *
     * @return list<array<string, mixed>>
     */
    private function recentEvents(): array
    {
        // Se conecta con la tabla de eventos en las tareas 1.4 y 1.12.
        return [];
    }

    /**
     * Fotos publicadas y eventos. Se oculta si está apagado en la
     * configuración o si todavía no hay fotos.
     *
     * @return array{photos: int, events: int}|null
     */
    private function stats(): ?array
    {
        $photos = $this->publishedPhotoCount();

        if (! config('photospeed.show_home_stats') || $photos === 0) {
            return null;
        }

        return ['photos' => $photos, 'events' => count($this->recentEvents())];
    }

    private function publishedPhotoCount(): int
    {
        // Se conecta con las fotos publicadas cuando exista la tabla (tarea 1.9).
        return 0;
    }
}
