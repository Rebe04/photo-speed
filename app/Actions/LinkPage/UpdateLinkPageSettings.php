<?php

namespace App\Actions\LinkPage;

use App\Models\PlatformSetting;

/**
 * Cuántos eventos muestra la página de enlaces y su texto corto (tarea 1.31).
 */
class UpdateLinkPageSettings
{
    public function handle(int $eventCount, ?string $tagline): void
    {
        PlatformSetting::current()->update([
            'link_page_event_count' => $eventCount,
            'link_page_tagline' => $tagline,
        ]);
    }
}
