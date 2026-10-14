<?php

namespace App\Actions\Photos;

use App\Enums\PhotoStatus;
use App\Models\Photo;
use App\Support\PhotoThumb;

/**
 * Props de resources/js/pages/admin/photos/hidden.tsx (tarea 1.19b): la
 * foto que el admin busca por su número, el que ve quien reclama al
 * ampliarla, y las fotos ocultas, la más reciente primero.
 */
class GetHiddenPhotos
{
    public const int PER_PAGE = 30;

    private const array RELATIONS = [
        'event:id,name,slug,event_date',
        'photographer:id,name',
        'photographer.photographerProfile:id,user_id,display_name',
        'hider:id,name',
    ];

    /**
     * @return array<string, mixed>
     */
    public function handle(?int $number): array
    {
        $found = $number === null ? null : Photo::query()->with(self::RELATIONS)->find($number);

        $hidden = Photo::query()
            ->where('status', PhotoStatus::Hidden)
            ->with(self::RELATIONS)
            // Las ocultas antes de esta tarea no tienen fecha: van al final.
            ->orderByRaw('hidden_at desc nulls last')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'search' => $number,
            'photo' => $found === null ? null : self::present($found),
            'hidden' => array_values(array_map(fn (Photo $photo): array => self::present($photo), $hidden->items())),
            'pagination' => [
                'currentPage' => $hidden->currentPage(),
                'lastPage' => $hidden->lastPage(),
                'prevUrl' => $hidden->previousPageUrl(),
                'nextUrl' => $hidden->nextPageUrl(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(Photo $photo): array
    {
        return [
            'id' => $photo->id,
            // Sin miniatura mientras sigue en el pipeline.
            'thumb' => $photo->thumb_path === null ? null : PhotoThumb::of($photo),
            'name' => $photo->original_name,
            'status' => $photo->status->value,
            'event' => [
                'name' => $photo->event->name,
                'slug' => $photo->event->slug,
                'date' => $photo->event->event_date->toDateString(),
            ],
            'photographer' => $photo->photographer->photographerProfile->display_name ?? $photo->photographer->name,
            'hiddenAt' => $photo->hidden_at?->toIso8601String(),
            'hiddenBy' => $photo->hider?->name,
            'reason' => $photo->hidden_reason,
        ];
    }
}
