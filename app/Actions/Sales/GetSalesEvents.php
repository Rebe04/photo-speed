<?php

namespace App\Actions\Sales;

use App\Models\Event;
use App\Models\Payment;
use App\Support\EventSales;
use Carbon\CarbonImmutable;

/**
 * Props de resources/js/pages/admin/sales/index.tsx (tarea 1.18b): los
 * eventos con ventas y sus cifras, el de la venta más reciente primero.
 */
class GetSalesEvents
{
    public const int PER_PAGE = 30;

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $query = Event::query()->select(['events.id', 'events.name', 'events.slug', 'events.event_date', 'events.city', 'events.organizer_id']);
        EventSales::join($query);

        $events = $query
            ->with('organizer:id,name', 'organizer.organizerProfile:id,user_id,organization_name')
            ->orderByDesc('sales.last_paid_at')
            ->orderByDesc('events.id')
            ->paginate(self::PER_PAGE);

        return [
            'events' => array_values(array_map(fn (Event $event): array => [
                ...self::summary($event),
                'lastPaidAt' => $event->getAttribute('last_paid_at') !== null
                    ? CarbonImmutable::parse($event->getAttribute('last_paid_at'))->toIso8601String()
                    : null,
                'sales' => EventSales::row((object) $event->getAttributes()),
            ], $events->items())),
            'pendingRefunds' => Payment::query()->whereNotNull('refund_due_at')->whereNull('refunded_at')->count(),
            'pagination' => [
                'currentPage' => $events->currentPage(),
                'lastPage' => $events->lastPage(),
                'prevUrl' => $events->previousPageUrl(),
                'nextUrl' => $events->nextPageUrl(),
            ],
        ];
    }

    /**
     * El evento como lo ve el admin en Ventas. Necesita
     * `organizer.organizerProfile` cargado.
     *
     * @return array{id: int, name: string, slug: string, date: string, city: string, organizer: string}
     */
    public static function summary(Event $event): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'slug' => $event->slug,
            'date' => $event->event_date->toDateString(),
            'city' => $event->city,
            'organizer' => $event->organizer->organizerProfile->organization_name ?? $event->organizer->name,
        ];
    }
}
