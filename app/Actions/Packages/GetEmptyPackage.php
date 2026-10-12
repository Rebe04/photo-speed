<?php

namespace App\Actions\Packages;

use App\Actions\PublicEvents\GetPublicEvent;
use App\Actions\PublicEvents\GetSelfieResults;
use App\Models\Entitlement;
use App\Models\Photo;
use App\Support\PackagePhotos;
use App\Support\PublicPhoto;
use App\Support\Revenue;
use App\Support\SelfieMatch;
use Illuminate\Database\Eloquent\Builder;

/**
 * La página de un paquete sin fotos (docs/ESPECIFICACION.md §3.3, tarea
 * 1.15b, resources/js/pages/public/packages/show.tsx): los tres pasos
 * mientras está abierto, y cómo se resolvió después.
 */
class GetEmptyPackage
{
    public function __construct(
        private readonly GetPublicEvent $publicEvent,
        private readonly GetSelfieResults $selfieResults,
    ) {}

    /** La búsqueda por selfie de este paquete, en la sesión (§6: nunca en la URL). */
    public static function selfieSessionKey(Entitlement $entitlement): string
    {
        return "packages.{$entitlement->id}.selfie";
    }

    /**
     * @return array{
     *     event: array<string, mixed>,
     *     package: array<string, mixed>,
     *     photos: list<array<string, mixed>>,
     *     selfie: array{found: bool, photos: list<array<string, mixed>>}|null,
     * }
     */
    public function handle(Entitlement $entitlement, ?SelfieMatch $match): array
    {
        $entitlement->loadMissing(['event.rules', 'event.sport', 'orderItem']);
        $event = $entitlement->event;
        $open = ResolveEmptyPackage::open($entitlement);

        return [
            'event' => $this->publicEvent->summary($event),
            'package' => [
                'id' => $entitlement->id,
                'bib' => $entitlement->bib_number,
                'price' => $entitlement->orderItem->price,
                'deadline' => $event->emptyPackageDeadline()?->toIso8601String(),
                // Sin resolver y pasado el plazo, ya venció aunque sales:settle no lo haya cerrado.
                'state' => $entitlement->resolution->value ?? ($open ? 'open' : 'expired'),
                'refundAmount' => $entitlement->refund_amount ?? Revenue::emptyPackageRefund($entitlement->orderItem->price, $event->platformFeeBps()),
            ],
            'photos' => $open ? [] : $this->present(PackagePhotos::of($entitlement), $event->name),
            'selfie' => $open && $match !== null ? $this->selfie($entitlement, $match) : null,
        ];
    }

    /**
     * Lo que tendría su paquete con la persona de su selfie: lo que el
     * comprador confirma (ConfirmPackageSelfie).
     *
     * @return array{found: bool, photos: list<array<string, mixed>>}
     */
    private function selfie(Entitlement $entitlement, SelfieMatch $match): array
    {
        $person = $this->selfieResults->person($entitlement->event, $match);

        if ($person === null) {
            return ['found' => false, 'photos' => []];
        }

        $photos = $this->present(
            PackagePhotos::query($entitlement->event_id, $entitlement->bib_number, $person->id, $entitlement->id),
            $entitlement->event->name,
        );

        return ['found' => $photos !== [], 'photos' => $photos];
    }

    /**
     * @param  Builder<Photo>  $photos
     * @return list<array<string, mixed>>
     */
    private function present(Builder $photos, string $eventName): array
    {
        return array_values($photos
            ->with('photographer.photographerProfile')
            ->orderByRaw('taken_at is null, taken_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Photo $photo): array => PublicPhoto::present($photo, $eventName))
            ->all());
    }
}
