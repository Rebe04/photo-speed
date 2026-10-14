<?php

namespace App\Actions\Photos;

use App\Enums\PhotoStatus;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Oculta una foto por un reclamo fundado (docs/ESPECIFICACION.md §6,
 * «Páginas legales», tarea 1.19b): la persona que sale en ella o el autor
 * de una foto que otro subió. Deja de verse en el evento y de venderse,
 * porque todo eso pide fotos listas; quien ya la compró la conserva
 * (PhotoAccess, PackagePhotos).
 *
 * Solo una foto lista: una que sigue en el pipeline la volvería a marcar
 * lista su job.
 */
class HidePhoto
{
    public function handle(Photo $photo, string $reason, User $admin): void
    {
        DB::transaction(function () use ($photo, $reason, $admin): void {
            $locked = Photo::query()->whereKey($photo->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PhotoStatus::Hidden) {
                throw ValidationException::withMessages(['photo' => __('This photo is already hidden.')]);
            }

            if ($locked->status !== PhotoStatus::Ready) {
                throw ValidationException::withMessages(['photo' => __('Only a ready photo can be hidden.')]);
            }

            $locked->forceFill([
                'status' => PhotoStatus::Hidden,
                'hidden_at' => now(),
                'hidden_by' => $admin->id,
                'hidden_reason' => $reason,
            ])->save();
        });
    }
}
