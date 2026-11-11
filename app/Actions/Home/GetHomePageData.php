<?php

namespace App\Actions\Home;

use App\Enums\HomeSection;
use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\HomeImage;
use App\Models\Photo;
use App\Support\EventCover;
use App\Support\HomeImages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * Props de la página de inicio (resources/js/pages/welcome.tsx).
 *
 * - Eventos, contador y precio de la foto: de los eventos publicados (1.12).
 *   Nunca con datos de ejemplo.
 * - Hero, «Así de rápido» e «Instantes»: salen del gestor de contenidos
 *   (1.24, tabla home_images). Un bloque sin fotos ahí usa el archivo de
 *   contenido de config/photospeed.php (PHOTOSPEED_HOME_CONTENT), y si
 *   tampoco está o viene incompleto, su respaldo del repositorio; un archivo
 *   dañado nunca rompe la página.
 */
class GetHomePageData
{
    /** Eventos de la sección «Eventos recientes»; la página los filtra por nombre, ciudad y deporte. */
    public const int RECENT_EVENTS = 24;

    /**
     * @return array{
     *     hero: array{image: array<string, mixed>, exposure: ?string, focal: list<float>, caption: ?string}|null,
     *     events: list<array<string, mixed>>,
     *     how: array{image: array<string, mixed>, bib: string|null, bibBox: list<float>|null}|null,
     *     moments: list<array<string, mixed>>,
     *     stats: array{photos: int, events: int}|null,
     *     photoPrice: int|null,
     * }
     */
    public function handle(): array
    {
        $content = $this->content();
        $managed = $this->managedImages();
        $moments = array_values(array_filter(array_map(
            HomeImages::picture(...),
            $managed->where('section', HomeSection::Moment)->sortBy([['position', 'asc'], ['id', 'asc']])->values()->all(),
        )));

        return [
            'hero' => $this->managedHero($managed) ?? $this->hero($content['hero'] ?? null),
            'events' => $this->recentEvents(),
            'how' => $this->managedHow($managed) ?? $this->how($content['how'] ?? null),
            'moments' => $moments !== [] ? $moments : $this->moments($content['moments'] ?? null),
            'stats' => $this->stats(),
            'photoPrice' => $this->lowestPhotoPrice(),
        ];
    }

    /**
     * Fotos del gestor de contenidos (1.24) que se pueden mostrar: con sus
     * versiones, la descripción y el crédito.
     *
     * @return Collection<int, HomeImage>
     */
    private function managedImages(): Collection
    {
        return HomeImage::query()
            ->whereNotNull('path')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (HomeImage $image): bool => $image->isPublishable())
            ->values();
    }

    /**
     * @param  Collection<int, HomeImage>  $managed
     * @return array{image: array<string, mixed>, exposure: ?string, focal: list<float>, caption: ?string}|null
     */
    private function managedHero(Collection $managed): ?array
    {
        $hero = $managed->firstWhere('section', HomeSection::Hero);
        $picture = $hero !== null ? HomeImages::picture($hero) : null;

        if ($hero === null || $picture === null) {
            return null;
        }

        // Ya viene recortada en la proporción del visor: el centro es el foco.
        return [
            'image' => $picture,
            'exposure' => $this->optionalString($hero->exposure),
            'focal' => [0.5, 0.5],
            'caption' => $this->optionalString($hero->caption),
        ];
    }

    /**
     * @param  Collection<int, HomeImage>  $managed
     * @return array{image: array<string, mixed>, bib: string|null, bibBox: list<float>|null}|null
     */
    private function managedHow(Collection $managed): ?array
    {
        $how = $managed->firstWhere('section', HomeSection::How);
        $picture = $how !== null ? HomeImages::picture($how) : null;

        if ($how === null || $picture === null) {
            return null;
        }

        return [
            'image' => $picture,
            // Sin dorsal, la página dice que se encontró con un selfie.
            'bib' => $this->optionalString($how->bib),
            'bibBox' => $this->fractions($how->bib_box, 4),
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
     * Eventos publicados más recientes de todos los deportes, con enlace a
     * su página (/eventos/{slug}). Primero los de fecha más reciente.
     *
     * @return list<array<string, mixed>>
     */
    private function recentEvents(): array
    {
        return array_values(Event::query()
            ->visibleToPublic()
            ->with('sport')
            ->withCount(['photos as ready_photos_count' => fn (Builder $photos) => $photos->where('status', PhotoStatus::Ready)])
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->limit(self::RECENT_EVENTS)
            ->get()
            ->map(fn (Event $event): array => [
                'slug' => $event->slug,
                'name' => $event->name,
                'sport' => $event->sport->name,
                'date' => $event->event_date->toDateString(),
                'city' => $event->city,
                'photoCount' => (int) $event->getAttribute('ready_photos_count'),
                'cover' => EventCover::picture($event),
                'focal' => [0.5, 0.5],
                'url' => route('events.show', $event),
            ])
            ->all());
    }

    /**
     * Fotos a la venta y eventos publicados. Se oculta si está apagado en la
     * configuración o si todavía no hay fotos.
     *
     * @return array{photos: int, events: int}|null
     */
    private function stats(): ?array
    {
        if (! config('photospeed.show_home_stats')) {
            return null;
        }

        $photos = Photo::query()
            ->where('status', PhotoStatus::Ready)
            ->whereHas('event', fn (Builder $events) => $events->visibleToPublic())
            ->count();

        return $photos === 0 ? null : ['photos' => $photos, 'events' => Event::query()->visibleToPublic()->count()];
    }

    /**
     * Precio más bajo de una foto suelta entre los eventos publicados, para
     * «Así de rápido». Null mientras no haya eventos.
     */
    private function lowestPhotoPrice(): ?int
    {
        $price = Event::query()
            ->visibleToPublic()
            ->join('event_rules', 'event_rules.event_id', '=', 'events.id')
            ->min('event_rules.photo_price');

        return $price === null ? null : (int) $price;
    }
}
