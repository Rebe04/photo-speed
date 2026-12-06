<?php

namespace App\Actions\Admin\Events;

use App\Actions\Events\CancelEvent;
use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Props de resources/js/pages/admin/events/index.tsx (tarea 1.41): los
 * eventos publicados de todos los organizadores, el más reciente primero,
 * con búsqueda por nombre. Desde aquí el superadmin cancela uno, y cada fila
 * dice de antemano si se borraría o quedaría oculto (CancelEvent).
 */
class GetAdminEvents
{
    public const int PER_PAGE = 25;

    /**
     * @return array<string, mixed>
     */
    public function handle(string $search, User $admin): array
    {
        $events = Event::query()
            ->where('status', '!=', EventStatus::Draft)
            // Sin importar tildes ni mayúsculas, como en Patrocinados.
            ->when($search !== '', fn (Builder $query) => $query->whereRaw(
                "translate(lower(name), 'ÁÉÍÓÚÜÑáéíóúüñ', 'aeiouunaeiouun') like ?",
                ['%'.addcslashes(Str::lower(Str::ascii($search)), '\%_').'%'],
            ))
            ->with('organizer:id,name', 'organizer.organizerProfile:id,user_id,organization_name')
            ->withCount([
                'photos',
                'orders',
                'sponsorPackages as sponsor_packages_count',
                'enrollments as photographers_count' => fn (Builder $enrollments) => $enrollments
                    ->whereIn('status', [EnrollmentStatus::Approved, EnrollmentStatus::Pending]),
            ])
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'search' => $search,
            'total' => $events->total(),
            'events' => array_values(array_map(fn (Event $event): array => [
                'id' => $event->id,
                'name' => $event->name,
                'date' => $event->event_date->toDateString(),
                'city' => $event->city,
                'organizer' => $event->organizer->organizerProfile->organization_name ?? $event->organizer->name,
                'status' => $event->status->value,
                'photos' => (int) $event->getAttribute('photos_count'),
                'orders' => (int) $event->getAttribute('orders_count'),
                'photographers' => (int) $event->getAttribute('photographers_count'),
                'canCancel' => $admin->can('cancel', $event),
                // Lo mismo que decide CancelEvent; los cupones no cuentan.
                'willDelete' => CancelEvent::deletable([
                    'photos' => (int) $event->getAttribute('photos_count'),
                    'orders' => (int) $event->getAttribute('orders_count'),
                    'sponsor_packages' => (int) $event->getAttribute('sponsor_packages_count'),
                    'coupons' => 0,
                ]),
                'cancelledAt' => $event->cancelled_at?->toIso8601String(),
                'cancellationReason' => $event->cancellation_reason,
            ], $events->items())),
            'pagination' => [
                'currentPage' => $events->currentPage(),
                'lastPage' => $events->lastPage(),
                'prevUrl' => $events->previousPageUrl(),
                'nextUrl' => $events->nextPageUrl(),
            ],
        ];
    }
}
