<?php

namespace App\Actions\Sponsorship;

use App\Enums\OrderStatus;
use App\Enums\SponsorPackageStatus;
use App\Enums\SponsorPaymentMethod;
use App\Models\Event;
use App\Models\PhotoDownload;
use App\Models\SponsorPackage;
use App\Support\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Props de resources/js/pages/admin/sponsored.tsx (docs/ESPECIFICACION.md
 * §3.6, tarea 1.28): los eventos patrocinados con su cupo, sus paquetes y
 * sus descargas, los comprobantes de transferencia por revisar (1.28b) y la
 * búsqueda de un evento para activarle el modo.
 */
class GetSponsoredEvents
{
    private const int RECEIPT_MINUTES = 30;

    /**
     * @return array<string, mixed>
     */
    public function handle(string $search): array
    {
        $events = Event::query()
            ->where('sponsored', true)
            ->with(['organizer:id,name', 'sponsorPackages' => fn ($packages) => $packages->whereIn('status', [SponsorPackageStatus::Approved, SponsorPackageStatus::InReview])->latest('id')])
            ->withCount(['orders as free_orders_count' => fn (Builder $orders) => $orders->where('status', OrderStatus::Paid)])
            ->latest('event_date')
            ->get();

        return [
            // Los comprobantes por revisar, el más viejo primero.
            'reviews' => SponsorPackage::query()
                ->where('status', SponsorPackageStatus::InReview)
                ->with(['event:id,name,organizer_id,status', 'event.organizer:id,name,email'])
                ->oldest('id')
                ->get()
                ->map(fn (SponsorPackage $package): array => [
                    ...$this->package($package),
                    'event' => ['id' => $package->event->id, 'name' => $package->event->name, 'status' => $package->event->status->value],
                    'organizer' => ['name' => $package->event->organizer->name, 'email' => $package->event->organizer->email],
                    'receiptUrl' => $package->receipt_path === null ? null : Media::disk()->temporaryUrl($package->receipt_path, now()->addMinutes(self::RECEIPT_MINUTES)),
                ])
                ->all(),
            'events' => $events->map(fn (Event $event): array => [
                ...$this->summary($event),
                'quota' => $event->sponsoredPhotosQuota(),
                'used' => $event->sponsoredPhotosUsed(),
                'orders' => (int) $event->getAttribute('free_orders_count'),
                'downloads' => PhotoDownload::query()->whereHas('photo', fn (Builder $photos) => $photos->where('event_id', $event->id))->count(),
                'packages' => $event->sponsorPackages->map(fn (SponsorPackage $package): array => $this->package($package))->all(),
            ])->all(),
            'search' => $search,
            'results' => $search === '' ? [] : $this->search($search),
            'methods' => array_map(fn (SponsorPaymentMethod $method): array => [
                'value' => $method->value,
                'label' => $method->label(),
            ], SponsorPaymentMethod::admin()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function package(SponsorPackage $package): array
    {
        return [
            'id' => $package->id,
            'photos' => $package->photos,
            'amount' => $package->amount,
            'method' => $package->method->label(),
            'reference' => $package->reference,
            'status' => $package->status->value,
            'statusLabel' => $package->status->label(),
            'source' => $package->source->value,
            'createdAt' => $package->created_at?->toIso8601String(),
        ];
    }

    /**
     * Los eventos todavía no patrocinados con ese nombre, para activarles el
     * modo. Sin importar tildes ni mayúsculas, aunque la base no sepa pasar
     * a minúscula una letra con tilde («MARTÍN»). Salen todos, también los
     * que ya no pueden cambiar (con fotos, empezados o cerrados), con el
     * motivo, para que el superadmin sepa por qué no se activa.
     *
     * @return array<int, array<string, mixed>>
     */
    private function search(string $search): array
    {
        $like = '%'.addcslashes(Str::lower(Str::ascii($search)), '\%_').'%';

        return Event::query()
            ->where('sponsored', false)
            ->whereRaw("translate(lower(name), 'ÁÉÍÓÚÜÑáéíóúüñ', 'aeiouunaeiouun') like ?", [$like])
            ->with('organizer:id,name')
            ->latest('event_date')
            ->limit(10)
            ->get()
            ->map(fn (Event $event): array => $this->summary($event))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Event $event): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'slug' => $event->slug,
            'status' => $event->status->value,
            'eventDate' => $event->event_date->toDateString(),
            'organizer' => $event->organizer->name,
            // Por qué ya no puede cambiar el modo; null: puede.
            'lockedReason' => $event->sponsoredLockedReason(),
        ];
    }
}
