<?php

namespace App\Actions\LinkPage;

use App\Enums\LinkIcon;
use App\Models\LinkPageLink;
use App\Models\PlatformSetting;

/**
 * Props de resources/js/pages/admin/links.tsx (tarea 1.31), sin las
 * estadísticas (GetLinkPageStats): la configuración de la página y todos los
 * enlaces, activos o no, en su orden.
 */
class GetLinkPageEditor
{
    /**
     * @return array{settings: array{eventCount: int, tagline: ?string}, links: list<array<string, mixed>>, icons: list<string>, pageUrl: string, qrUrl: string}
     */
    public function handle(): array
    {
        $settings = PlatformSetting::current();

        return [
            'settings' => [
                'eventCount' => $settings->link_page_event_count,
                'tagline' => $settings->link_page_tagline,
            ],
            'links' => array_values(LinkPageLink::query()
                ->ordered()
                ->get()
                ->map(fn (LinkPageLink $link): array => [
                    'id' => $link->id,
                    'title' => $link->title,
                    'url' => $link->url,
                    'icon' => $link->icon->value,
                    'active' => $link->is_active,
                ])
                ->all()),
            'icons' => array_map(fn (LinkIcon $icon): string => $icon->value, LinkIcon::cases()),
            'pageUrl' => route('links.show'),
            'qrUrl' => route('links.qr'),
        ];
    }
}
