<?php

namespace App\Actions\Orders;

use App\Actions\PublicEvents\GetSelfieResults;
use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\Photo;
use App\Support\BibNumber;
use App\Support\CartLine;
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
 * - El paquete por cara, solo si su persona es la de la búsqueda por selfie
 *   de esta sesión. Si esa persona ya tiene dorsal, es el paquete del dorsal.
 *
 * Se quitan, con su motivo, lo que ya no se vende, lo repetido y las fotos
 * sueltas que un paquete del mismo carrito ya incluye.
 */
class PriceCart
{
    public function __construct(private readonly GetSelfieResults $selfieResults) {}

    /**
     * @param  list<array{id: string, type: string, photo?: int|null, bib?: string|null, person?: int|null}>  $items
     * @param  SelfieMatch|null  $match  la búsqueda por selfie de la sesión en este evento
     */
    public function handle(Event $event, array $items, ?SelfieMatch $match, ?CarbonImmutable $at = null): PricedCart
    {
        $at ??= CarbonImmutable::now();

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
                $keep($item, $this->package($event, $item, $match, $at));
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
     */
    private function package(Event $event, array $item, ?SelfieMatch $match, CarbonImmutable $at): CartLine|string
    {
        // Antes de abrir las ventas solo se vende el paquete en preventa (1.33).
        if (! $event->salesOpen($at) && ! $event->isPresaleOpen($at)) {
            return __('Sales for this event have not opened yet.');
        }

        if (($item['person'] ?? null) !== null) {
            return $this->personPackage($event, $item['id'], (int) $item['person'], $match, $at);
        }

        $bib = BibNumber::normalize((string) ($item['bib'] ?? ''));

        if ($bib === null) {
            return __('This package is no longer for sale.');
        }

        return $this->bibPackage($event, $item['id'], $bib, $at);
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
        if ($this->readyPhotos($event)->whereHas('bibDetections', $this->confirmedBib($bib))->exists()) {
            return CartLine::bibPackage($id, $bib, (int) $event->packagePriceAt($at));
        }

        // Un paquete solo se vende a quien ya tiene fotos, también en la
        // preventa (§3.3, 1.15c).
        return __('There are no photos with bib :bib yet.', ['bib' => BibNumber::pad((int) $bib, $event->rules?->bib_digits)]);
    }

    /**
     * El paquete por cara (§3.3): solo el de la persona de la búsqueda por
     * selfie de esta sesión, para que nadie compre las fotos de la cara de
     * otro. Es la primera persona de la búsqueda que todavía existe.
     */
    private function personPackage(Event $event, string $id, int $personId, ?SelfieMatch $match, CarbonImmutable $at): CartLine|string
    {
        if ($match === null) {
            return __('Your selfie search expired. Search again with your selfie to buy this package.');
        }

        $person = $this->selfieResults->person($event, $match);

        if ($person === null || $person->id !== $personId) {
            return __('This package is not from your last selfie search. Search again with your selfie to buy it.');
        }

        // Su persona ya tiene dorsal: el paquete es el de ese dorsal.
        if ($person->bib_number !== null) {
            return $this->bibPackage($event, $id, $person->bib_number, $at);
        }

        // Sin caras (el evento borró sus datos faciales, 1.11d) no cubre nada.
        if (! $this->readyPhotos($event)->whereHas('faceDetections', fn (Builder $faces) => $faces->where('face_person_id', $person->id))->exists()) {
            return __('This package no longer has photos.');
        }

        return CartLine::personPackage($id, $person, (int) $event->packagePriceAt($at));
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
                'bibDetections' => fn (Relation $detections) => $detections->select(['id', 'photo_id', 'bib_number', 'status'])->where('status', BibDetectionStatus::Confirmed),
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
