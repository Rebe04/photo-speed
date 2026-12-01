<?php

namespace App\Actions\PublicEvents;

use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Support\BibFaceChoice;
use App\Support\PackagePhotos;
use App\Support\PublicPhoto;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resultados de la búsqueda por dorsal (1.12, resources/js/pages/public/events/results.tsx).
 *
 * La cara manda y el dorsal solo busca (1.36): si el dorsal tiene caras
 * (GetBibFaces), primero se pregunta «¿Cuál eres tú?» y, con la cara
 * elegida, se muestran sus fotos: las de su cara y las de su dorsal leído
 * sin cara, que son su paquete. Las demás con su dorsal confirmado van
 * aparte, en «Más fotos donde podrías salir», y se compran sueltas.
 *
 * Sin caras (un evento que no las tiene o las borró), las fotos con el
 * dorsal confirmado y el paquete del dorsal, como antes. Una foto con varios
 * competidores aparece al buscar cada uno. Sin paginar: el paquete cubre
 * todas.
 */
class SearchPhotosByBib
{
    public function __construct(
        private readonly GetPublicEvent $publicEvent,
        private readonly GetBibFaces $bibFaces,
    ) {}

    /**
     * @param  string  $bib  normalizado con BibNumber
     * @param  BibFaceChoice|null  $choice  la cara que eligió esta sesión
     * @return array{
     *     event: array<string, mixed>,
     *     bib: string,
     *     faces: list<array{face: int, photoCount: int, crop: array<string, mixed>}>,
     *     chosen: array{face: int, photoCount: int, crop: array<string, mixed>}|null,
     *     package: array{bib: string, person: int|null}|null,
     *     photos: list<array<string, mixed>>,
     *     otherPhotos: list<array<string, mixed>>,
     * }
     */
    public function handle(Event $event, string $bib, ?BibFaceChoice $choice = null): array
    {
        $result = [
            'event' => $this->publicEvent->summary($event),
            'bib' => $bib,
            'faces' => [],
            'chosen' => null,
            'package' => null,
            'photos' => [],
            'otherPhotos' => [],
        ];
        $present = fn (Photo $photo): array => PublicPhoto::present($photo, $event->name);
        $people = $this->bibFaces->people($event, $bib);
        $faces = $this->bibFaces->present($people, $bib);

        // Sin caras: el paquete del dorsal, como antes de la 1.36.
        if ($faces === []) {
            $photos = $this->ordered($this->bibPhotos($event, $bib))->get();

            return [
                ...$result,
                'package' => $this->sellsPackage($event, $photos->count()) ? ['bib' => $bib, 'person' => null] : null,
                'photos' => array_values($photos->map($present)->all()),
            ];
        }

        $chosen = $choice !== null && $choice->bib === $bib
            ? array_find($faces, fn (array $face): bool => $face['person'] === $choice->person)
            : null;

        // Al navegador no va el id de la persona: se elige por la cara.
        $public = fn (array $face): array => ['face' => $face['face'], 'photoCount' => $face['photoCount'], 'crop' => $face['crop']];

        if ($chosen === null) {
            return [...$result, 'faces' => array_map($public, $faces)];
        }

        $covered = $this->ordered(PackagePhotos::query($event->id, $bib, $chosen['person']))->get();
        $others = $this->ordered($this->bibPhotos($event, $bib)->whereKeyNot($covered->modelKeys()))->get();

        return [
            ...$result,
            'chosen' => $public($chosen),
            'package' => $this->sellsPackage($event, $covered->count()) ? ['bib' => $bib, 'person' => $chosen['person']] : null,
            'photos' => array_values($covered->map($present)->all()),
            'otherPhotos' => array_values($others->map($present)->all()),
        ];
    }

    /**
     * El paquete se ofrece si cubre las fotos del mínimo (§3.3, 1.40): al
     * menos una, y en la venta normal las de las reglas. Con menos, las
     * fotos se compran sueltas. El carrito lo vuelve a revisar (PriceCart).
     */
    private function sellsPackage(Event $event, int $photos): bool
    {
        return $photos > 0 && $photos >= $event->packageMinPhotosAt();
    }

    /**
     * Las fotos listas con el dorsal confirmado, lo haya leído el OCR,
     * puesto el organizador o el admin, o dado la cara (§4.3).
     *
     * @return Builder<Photo>
     */
    private function bibPhotos(Event $event, string $bib): Builder
    {
        return Photo::query()
            ->whereBelongsTo($event)
            ->where('status', PhotoStatus::Ready)
            ->whereHas('bibDetections', fn (Builder $detections) => $detections
                ->where('bib_number', $bib)
                ->where('status', BibDetectionStatus::Confirmed));
    }

    /**
     * En el orden en que se tomaron.
     *
     * @param  Builder<Photo>  $photos
     * @return Builder<Photo>
     */
    private function ordered(Builder $photos): Builder
    {
        return $photos
            ->with('photographer.photographerProfile')
            ->orderByRaw('taken_at is null, taken_at')
            ->orderBy('id');
    }
}
