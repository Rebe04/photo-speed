<?php

namespace App\Actions\Orders;

use App\Actions\PublicEvents\GetBibFaces;
use App\Actions\PublicEvents\GetSelfieResults;
use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Support\BibFaceChoice;
use App\Support\BibFaceChoices;
use App\Support\BibNumber;
use App\Support\CartLine;
use App\Support\PackagePhotos;
use App\Support\PricedCart;
use App\Support\SelfieMatch;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Valida el carrito del navegador y le pone los precios del servidor
 * (docs/ESPECIFICACION.md §4.3, tarea 1.13). El navegador guarda el precio
 * del momento en que se agregó cada ítem; aquí se recalcula:
 *
 * - La foto suelta, siempre a su precio normal, también en la preventa.
 * - El paquete, con `Event::packagePriceAt()`, solo si su dorsal o su
 *   persona ya tiene fotos listas (§3.3, 1.15c).
 * - El paquete de una persona (1.36), solo si es de esta sesión: la de su
 *   búsqueda por selfie o una de las caras que eligió, una por dorsal. Cubre
 *   sus fotos y las de su dorsal leído sin cara (PackagePhotos).
 * - El paquete solo del dorsal, solo si ese dorsal no tiene caras: con
 *   caras, el comprador elige la suya primero.
 *
 * Se quitan, con su motivo, lo que ya no se vende, lo repetido y las fotos
 * sueltas que un paquete del mismo carrito ya incluye.
 */
class PriceCart
{
    public function __construct(
        private readonly GetSelfieResults $selfieResults,
        private readonly GetBibFaces $bibFaces,
    ) {}

    /**
     * @param  list<array{id: string, type: string, photo?: int|null, bib?: string|null, person?: int|null}>  $items
     * @param  SelfieMatch|null  $match  la búsqueda por selfie de la sesión en este evento
     * @param  BibFaceChoices|null  $choices  las caras que eligió en esta sesión, una por dorsal (1.36)
     */
    public function handle(Event $event, array $items, ?SelfieMatch $match, ?CarbonImmutable $at = null, ?BibFaceChoices $choices = null): PricedCart
    {
        $at ??= CarbonImmutable::now();
        $people = $this->sessionPeople($event, $match, $choices);

        /** @var array<string, CartLine> $lines por id del carrito */
        $lines = [];
        $keys = [];
        $removed = [];

        // Lo quitado lleva qué era: el navegador ya lo sacó de su carrito.
        $keep = function (array $item, CartLine|string $result) use (&$lines, &$keys, &$removed): void {
            $remove = fn (string $reason): array => [
                'id' => $item['id'],
                'type' => $item['type'],
                'bib' => $item['bib'] ?? null,
                'person' => $item['person'] ?? null,
                'reason' => $reason,
            ];

            if (is_string($result)) {
                $removed[] = $remove($result);
            } elseif (isset($keys[$result->key()])) {
                $removed[] = $remove(__('It is already in your cart.'));
            } else {
                $keys[$result->key()] = true;
                $lines[$item['id']] = $result;
            }
        };

        // Primero los paquetes: de ellos depende qué fotos sueltas sobran.
        foreach ($items as $item) {
            if ($item['type'] === 'package') {
                $keep($item, $this->package($event, $item, $people, $at));
            }
        }

        $packages = array_values($lines);
        $photos = $this->photos($event, $items);

        foreach ($items as $item) {
            if ($item['type'] !== 'photo') {
                continue;
            }

            $keep($item, $this->photo($event, $item['id'], $photos->get((int) ($item['photo'] ?? 0)), $packages, $at));
        }

        // En el orden del carrito.
        $ordered = [];

        foreach ($items as $item) {
            if (isset($lines[$item['id']])) {
                $ordered[] = $lines[$item['id']];
                unset($lines[$item['id']]);
            }
        }

        return new PricedCart($ordered, $removed);
    }

    /**
     * @param  array{id: string, type: string, photo?: int|null, bib?: string|null, person?: int|null}  $item
     * @param  Closure(): array<int, array{person: FacePerson, bib: string|null}>  $people
     */
    private function package(Event $event, array $item, Closure $people, CarbonImmutable $at): CartLine|string
    {
        // Antes de abrir las ventas solo se vende el paquete en preventa (1.33).
        if (! $event->salesOpen($at) && ! $event->isPresaleOpen($at)) {
            return __('Sales for this event have not opened yet.');
        }

        if (($item['person'] ?? null) !== null) {
            return $this->personPackage($event, $item['id'], (int) $item['person'], $people(), $at);
        }

        $bib = BibNumber::normalize((string) ($item['bib'] ?? ''));

        if ($bib === null) {
            return __('This package is no longer for sale.');
        }

        // Un dorsal con caras se compra eligiendo la suya (1.36): así no se
        // lleva las fotos de otra persona que quedó con su número.
        if ($this->bibFaces->people($event, $bib) !== []) {
            return __('Choose your face to buy the package of bib :bib.', ['bib' => BibNumber::pad((int) $bib, $event->rules?->bib_digits)]);
        }

        return $this->bibPackage($event, $item['id'], $bib, $at);
    }

    /**
     * Las personas que esta sesión puede comprar, con su dorsal: las caras
     * que eligió, una por dorsal, si todavía son de ese dorsal, y la de su
     * búsqueda por selfie, con el dorsal que le dio la cara (1.36).
     *
     * @return Closure(): array<int, array{person: FacePerson, bib: string|null}>
     */
    private function sessionPeople(Event $event, ?SelfieMatch $match, ?BibFaceChoices $choices): Closure
    {
        $people = null;

        return function () use (&$people, $event, $match, $choices): array {
            if ($people !== null) {
                return $people;
            }

            $people = [];
            $chosen = array_values(array_filter(
                $choices?->all() ?? [],
                fn (BibFaceChoice $choice): bool => in_array($choice->person, $this->bibFaces->people($event, $choice->bib), true),
            ));

            if ($chosen !== []) {
                $found = FacePerson::query()
                    ->whereBelongsTo($event)
                    ->whereKey(array_map(fn (BibFaceChoice $choice): int => $choice->person, $chosen))
                    ->get()
                    ->keyBy('id');

                foreach ($chosen as $choice) {
                    $person = $found->get($choice->person);

                    if ($person !== null) {
                        $people[$person->id] ??= ['person' => $person, 'bib' => $choice->bib];
                    }
                }
            }

            $selfie = $match !== null ? $this->selfieResults->person($event, $match) : null;

            if ($selfie !== null) {
                $people[$selfie->id] ??= ['person' => $selfie, 'bib' => $selfie->bib_number];
            }

            return $people;
        };
    }

    /**
     * La foto suelta, siempre a su precio normal, también en la preventa (§4.3).
     *
     * @param  list<CartLine>  $packages
     */
    private function photo(Event $event, string $id, ?Photo $photo, array $packages, CarbonImmutable $at): CartLine|string
    {
        // En el evento patrocinado se descarga gratis el paquete (§3.6, 1.28).
        if ($event->sponsored) {
            return __('In this event your photos are free with the package of your bib.');
        }

        // Las sueltas esperan a que abran las ventas (1.33).
        if (! $event->salesOpen($at)) {
            return __('Single photos go on sale when sales open.');
        }

        if ($photo === null) {
            return __('This photo is no longer for sale.');
        }

        if (array_any($packages, fn (CartLine $package): bool => $package->covers($photo))) {
            return __('It is included in your package.');
        }

        return CartLine::photo($id, $photo, (int) $event->rules?->photo_price);
    }

    private function bibPackage(Event $event, string $id, string $bib, CarbonImmutable $at): CartLine|string
    {
        $photos = $this->readyPhotos($event)->whereHas('bibDetections', $this->confirmedBib($bib))->count();

        // Un paquete solo se vende a quien ya tiene fotos, también en la
        // preventa (§3.3, 1.15c).
        if ($photos === 0) {
            return __('There are no photos with bib :bib yet.', ['bib' => BibNumber::pad((int) $bib, $event->rules?->bib_digits)]);
        }

        return $this->belowMinimum($event, $photos, $at) ?? CartLine::bibPackage($id, $bib, (int) $event->packagePriceAt($at));
    }

    /**
     * Con menos fotos que el mínimo de las reglas el paquete no se vende:
     * sus sueltas salen más baratas (§3.3, 1.40). Null: alcanza.
     */
    private function belowMinimum(Event $event, int $photos, CarbonImmutable $at): ?string
    {
        $minimum = $event->packageMinPhotosAt($at);

        return $photos < $minimum
            ? (string) __('The package is offered from :count photos. Buy your photos separately.', ['count' => $minimum])
            : null;
    }

    /**
     * El paquete de una persona (§3.3, 1.36): solo el de una persona de esta
     * sesión, para que nadie compre las fotos de la cara de otro. Cubre sus
     * fotos y las de su dorsal leído sin cara.
     *
     * @param  array<int, array{person: FacePerson, bib: string|null}>  $people
     */
    private function personPackage(Event $event, string $id, int $personId, array $people, CarbonImmutable $at): CartLine|string
    {
        if ($people === []) {
            return __('Your search expired. Search again by bib or with your selfie to buy this package.');
        }

        if (! isset($people[$personId])) {
            return __('This package is not from your last search. Search again to buy it.');
        }

        ['person' => $person, 'bib' => $bib] = $people[$personId];

        $photos = PackagePhotos::query($event->id, $bib, $person->id)->count();

        // Sin fotos (el evento borró sus datos faciales, 1.11d) no se vende.
        if ($photos === 0) {
            return __('This package no longer has photos.');
        }

        return $this->belowMinimum($event, $photos, $at) ?? CartLine::personPackage($id, $person, $bib, (int) $event->packagePriceAt($at));
    }

    /**
     * Las fotos sueltas del carrito que se venden: del evento y listas.
     *
     * @param  list<array{id: string, type: string, photo?: int|null, bib?: string|null, person?: int|null}>  $items
     * @return Collection<int, Photo>
     */
    private function photos(Event $event, array $items): Collection
    {
        $ids = array_values(array_unique(array_map(
            fn (array $item): int => (int) ($item['photo'] ?? 0),
            array_filter($items, fn (array $item): bool => $item['type'] === 'photo'),
        )));

        if ($ids === []) {
            return new Collection;
        }

        return $this->readyPhotos($event)
            ->whereKey($ids)
            ->with([
                'photographer.photographerProfile',
                'faceDetections:id,photo_id,face_person_id',
                'bibDetections' => fn (Relation $detections) => $detections->select(['id', 'photo_id', 'face_detection_id', 'bib_number', 'status'])->where('status', BibDetectionStatus::Confirmed),
            ])
            ->get()
            ->keyBy('id');
    }

    /**
     * @return Builder<Photo>
     */
    private function readyPhotos(Event $event): Builder
    {
        return Photo::query()->whereBelongsTo($event)->where('status', PhotoStatus::Ready);
    }

    /**
     * @return Closure(Builder<BibDetection>): Builder<BibDetection>
     */
    private function confirmedBib(string $bib): Closure
    {
        return fn (Builder $detections): Builder => $detections
            ->where('bib_number', $bib)
            ->where('status', BibDetectionStatus::Confirmed);
    }
}
