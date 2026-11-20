<?php

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use App\Support\EventCover;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de resources/js/pages/photographer/events/index.tsx: los eventos en
 * los que el fotógrafo está inscrito y los que tienen inscripciones abiertas,
 * los más próximos primero.
 */
class GetPhotographerEvents
{
    /**
     * @return array{enrolled: list<array<string, mixed>>, available: list<array<string, mixed>>}
     */
    public function handle(User $photographer): array
    {
        $statuses = $photographer->enrollments()->pluck('status', 'event_id');

        // El cierre de inscripciones es a más tardar el día antes del evento:
        // un evento de hoy o pasado ya no recibe fotógrafos nuevos.
        $events = Event::query()
            ->with(['sport', 'rules'])
            ->withCount(['enrollments as approved_count' => fn (Builder $query) => $query->where('status', EnrollmentStatus::Approved)])
            ->whereIn('status', [EventStatus::Published, EventStatus::Selling])
            ->whereHas('rules')
            ->where(fn (Builder $query) => $query
                ->where('event_date', '>', today())
                ->orWhereIn('id', $statuses->keys()))
            ->orderBy('event_date')
            ->orderBy('id')
            ->get();

        $enrolled = $events->filter(fn (Event $event): bool => $statuses->has($event->id));
        $available = $events->reject(fn (Event $event): bool => $statuses->has($event->id))
            ->filter(fn (Event $event): bool => $event->isOpenForEnrollment());

        return [
            'enrolled' => array_values($enrolled->map(fn (Event $event): array => $this->summary($event, $statuses->get($event->id)))->all()),
            'available' => array_values($available->map(fn (Event $event): array => $this->summary($event, null))->all()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Event $event, ?EnrollmentStatus $status): array
    {
        /** @var int $approved */
        $approved = $event->getAttribute('approved_count');

        return [
            'slug' => $event->slug,
            'name' => $event->name,
            'sport' => $event->sport->name,
            'eventDate' => $event->event_date->toDateString(),
            'city' => $event->city,
            'cover' => EventCover::picture($event),
            'enrollmentMode' => $event->rules?->enrollment_mode->value,
            'enrollmentClosesAt' => $event->enrollmentClosesAt()?->toIso8601String(),
            'isOpen' => $event->isOpenForEnrollment(),
            'spotsLeft' => $event->photographerSpotsLeft($approved),
            'enrollmentStatus' => $status?->value,
            // Que lo vea antes de entrar: cobra por fuera (§3.6, 1.28).
            'sponsored' => $event->sponsored,
        ];
    }
}
