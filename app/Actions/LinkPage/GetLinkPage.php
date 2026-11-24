<?php

namespace App\Actions\LinkPage;

use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\LinkPageLink;
use App\Models\PlatformSetting;
use App\Support\EventCover;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de resources/js/pages/public/links.tsx (docs/ESPECIFICACION.md §8,
 * tarea 1.31): los N eventos públicos más recientes y los enlaces activos,
 * cada fila con la ruta que registra el clic.
 */
class GetLinkPage
{
    /**
     * @return array{tagline: ?string, events: list<array<string, mixed>>, links: list<array<string, mixed>>}
     */
    public function handle(): array
    {
        $settings = PlatformSetting::current();

        return [
            'tagline' => $settings->link_page_tagline,
            'events' => $this->events($settings->link_page_event_count),
            'links' => array_values(LinkPageLink::query()
                ->where('is_active', true)
                ->ordered()
                ->get()
                ->map(fn (LinkPageLink $link): array => [
                    'id' => $link->id,
                    'title' => $link->title,
                    'icon' => $link->icon->value,
                    'href' => route('links.go', $link->id),
                ])
                ->all()),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function events(int $count): array
    {
        if ($count <= 0) {
            return [];
        }

        return array_values(Event::query()
            ->visibleToPublic()
            ->withCount(['photos as ready_photos_count' => fn (Builder $photos) => $photos->where('status', PhotoStatus::Ready)])
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->limit($count)
            ->get()
            ->map(fn (Event $event): array => [
                'slug' => $event->slug,
                'name' => $event->name,
                'date' => $event->event_date->toDateString(),
                'photoCount' => (int) $event->getAttribute('ready_photos_count'),
                'thumbnail' => EventCover::picture($event)['src'] ?? null,
                'href' => route('links.event', $event->slug),
            ])
            ->all());
    }
}
