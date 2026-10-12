<?php

namespace App\Actions\Sales;

use App\Enums\BeneficiaryType;
use App\Enums\EnrollmentStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use App\Support\PhotoSales;
use Illuminate\Support\Collection;

/**
 * Ranking de los fotógrafos de un evento por fotos vendidas
 * (resources/js/pages/photographer/events/ranking.tsx, tarea 1.17), para
 * sus fotógrafos: fotos subidas, vendidas y lo ganado en cada puesto. Quien
 * lo mira ve su nombre en su puesto; los demás salen como «Fotógrafo N»,
 * con N su puesto, y sin nada que los identifique.
 *
 * El organizador que además fotografía su evento no ve lo ganado por los
 * demás: con la pestaña «Ventas» (GetEventSales), que sí lleva nombres,
 * sabría lo que gana cada uno (§12, decisión 22).
 */
class GetEventRanking
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event, User $viewer): array
    {
        $isOrganizer = $event->organizer_id === $viewer->id;
        $ranking = $this->rows($event, byEarnings: ! $isOrganizer);

        return [
            'event' => [
                'slug' => $event->slug,
                'name' => $event->name,
                'date' => $event->event_date->toDateString(),
            ],
            'packagesPending' => PhotoSales::packagesPending($event->id),
            'ranking' => $ranking->values()->map(fn (array $row, int $index): array => [
                'position' => $index + 1,
                'name' => $row['user_id'] === $viewer->id ? $row['name'] : null,
                'isViewer' => $row['user_id'] === $viewer->id,
                'uploaded' => $row['uploaded'],
                'sold' => $row['sold'],
                'earned' => $isOrganizer && $row['user_id'] !== $viewer->id ? null : $row['earned'],
            ])->all(),
        ];
    }

    /**
     * Los fotógrafos aprobados, también los que no han subido fotos, y los
     * que tengan fotos aunque ya no estén aprobados, de más a menos fotos
     * vendidas. Desempata lo ganado, si se puede ver, y luego lo subido.
     *
     * @return Collection<int, array{user_id: int, name: string, uploaded: int, sold: int, earned: int}>
     */
    public function rows(Event $event, bool $byEarnings = true): Collection
    {
        $sold = PhotoSales::query()
            ->where('event_id', $event->id)
            ->groupBy('photographer_id')
            ->selectRaw('photographer_id, count(*) as sold')
            ->pluck('sold', 'photographer_id');

        $earned = PhotoSales::ledger(BeneficiaryType::Photographer)
            ->where('orders.event_id', $event->id)
            ->groupBy('ledger_entries.beneficiary_id')
            ->selectRaw('ledger_entries.beneficiary_id, sum(ledger_entries.amount) as earned')
            ->pluck('earned', 'beneficiary_id');

        return $event->enrollments()
            ->where(fn ($enrollments) => $enrollments
                ->where('status', EnrollmentStatus::Approved)
                ->orWhere('photos_count', '>', 0))
            ->with('photographer.photographerProfile')
            ->orderBy('id')
            ->get()
            ->map(fn (EventPhotographer $enrollment): array => [
                'user_id' => $enrollment->user_id,
                'name' => $enrollment->photographer->photographerProfile->display_name ?? $enrollment->photographer->name,
                'uploaded' => $enrollment->photos_count,
                'sold' => (int) ($sold[$enrollment->user_id] ?? 0),
                'earned' => (int) ($earned[$enrollment->user_id] ?? 0),
            ])
            ->sortBy(array_values(array_filter([
                ['sold', 'desc'],
                $byEarnings ? ['earned', 'desc'] : null,
                ['uploaded', 'desc'],
            ])))
            ->values();
    }
}
