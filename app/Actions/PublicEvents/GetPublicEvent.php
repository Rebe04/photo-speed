<?php

namespace App\Actions\PublicEvents;

use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use App\Support\EventCover;
use App\Support\PublicPhoto;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de la página pública del evento (1.12, resources/js/pages/public/events/show.tsx).
 * El resumen del evento lo usan también los resultados por dorsal y las
 * fotos no identificadas.
 */
class GetPublicEvent
{
    /** Fotos de muestra de «Así se ven las fotos»: dos filas en escritorio, cuatro en el celular. */
    public const int SAMPLE_SIZE = 12;

    /**
     * @return array{event: array<string, mixed>, photographers: list<string>, gallery: list<array<string, mixed>>}
     */
    public function handle(Event $event): array
    {
        $gallery = $this->readyPhotos($event)
            ->with('photographer.photographerProfile')
            ->latest('id')
            ->limit(self::SAMPLE_SIZE)
            ->get();

        return [
            'event' => $this->summary($event),
            'photographers' => $this->photographers($event),
            'gallery' => array_values($gallery->map(fn (Photo $photo): array => PublicPhoto::present($photo, $event->name))->all()),
        ];
    }

    /**
     * Lo que muestra cada página pública del evento: datos, portada, rango
     * de dorsales y precios. Durante la preventa, `packagePrice` es el de
     * preventa y `regularPackagePrice` el normal (§3.1); las fotos sueltas
     * siempre van a su precio normal (§4.3).
     *
     * Sin dorsales (1.23) no se busca por dorsal y el apartado de fotos no
     * identificadas muestra todas las fotos del evento: `unidentifiedCount`
     * son todas las fotos listas.
     *
     * @return array<string, mixed>
     */
    public function summary(Event $event): array
    {
        $event->loadMissing(['rules', 'sport']);
        // Publicar exige las reglas (§3.1): un evento público siempre las tiene.
        $rules = $event->rules ?? abort(404);
        $presaleOpen = $event->isPresaleOpen();
        $photoCount = $this->readyPhotos($event)->count();

        return [
            'slug' => $event->slug,
            'name' => $event->name,
            'sport' => $event->sport->name,
            'date' => $event->event_date->toDateString(),
            'startTime' => $event->start_time !== null ? substr($event->start_time, 0, 5) : null,
            'city' => $event->city,
            'venue' => $event->venue,
            'cover' => EventCover::picture($event),
            'bibRange' => $rules->bib_min !== null && $rules->bib_max !== null ? [$rules->bib_min, $rules->bib_max] : null,
            // Cifras de los dorsales si se imprimen con ceros (1.34): el 5 se muestra «005».
            'bibDigits' => $rules->bib_min !== null ? $rules->bib_digits : null,
            'photoPrice' => $rules->photo_price,
            'packagePrice' => $event->packagePriceAt(),
            'regularPackagePrice' => $event->sponsored ? 0 : $rules->package_price,
            // Fotos desde las que se ofrece el paquete (1.40); 1 en la
            // preventa y en el patrocinado.
            'packageMinPhotos' => $event->packageMinPhotosAt(),
            // Patrocinado: el competidor descarga gratis el paquete de su
            // dorsal o de su persona; no hay fotos sueltas (§3.6, 1.28).
            'sponsored' => $event->sponsored,
            // La preventa abierta; su cierre es null en la apertura manual
            // todavía sin abrir (1.33), que no tiene hora.
            'presaleOpen' => $presaleOpen,
            'presaleEndsAt' => $presaleOpen ? $event->presaleEndsAt()?->toIso8601String() : null,
            // Apertura de ventas (1.33): antes solo se vende el paquete en
            // preventa y, sin preventa, no se muestran fotos.
            'salesOpen' => $event->salesOpen(),
            'salesOpensAt' => $event->salesOpen() ? null : $event->salesOpensAt()?->toIso8601String(),
            'showsPhotos' => $event->showsPhotos(),
            'salesEndAt' => $rules->sales_end_at?->toIso8601String(),
            'salesEnded' => $event->salesEnded(),
            'photoCount' => $photoCount,
            'usesBibs' => $event->uses_bibs,
            'unidentifiedCount' => $event->uses_bibs
                ? Photo::query()->whereBelongsTo($event)->unidentified()->count()
                : $photoCount,
            // Sin fotos no hay a quién encontrar, y sin caras no hay dónde buscar (§6, 1.11d).
            'selfieSearch' => $photoCount > 0 && ! $event->facesDeleted(),
        ];
    }

    /**
     * Quienes tienen fotos listas en el evento, por su nombre público.
     *
     * @return list<string>
     */
    private function photographers(Event $event): array
    {
        return array_values(User::query()
            ->whereHas('photos', fn (Builder $photos) => $photos->whereBelongsTo($event)->where('status', PhotoStatus::Ready))
            ->with('photographerProfile')
            ->get()
            ->map(fn (User $user): string => $user->photographerProfile->display_name ?? $user->name)
            ->sort()
            ->all());
    }

    /**
     * @return Builder<Photo>
     */
    private function readyPhotos(Event $event): Builder
    {
        return Photo::query()->whereBelongsTo($event)->where('status', PhotoStatus::Ready);
    }
}
