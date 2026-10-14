<?php

namespace App\Actions\Photos;

use App\Enums\PhotoStatus;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vuelve a mostrar una foto oculta (tarea 1.19b), por ejemplo si el reclamo
 * no era fundado: vuelve a estar lista, a verse y a venderse. Si nunca
 * registró sus caras, el rescate (1.10b) la encola.
 */
class UnhidePhoto
{
    public function handle(Photo $photo): void
    {
        DB::transaction(function () use ($photo): void {
            $locked = Photo::query()->whereKey($photo->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PhotoStatus::Hidden) {
                throw ValidationException::withMessages(['photo' => __('This photo is not hidden.')]);
            }

            $locked->forceFill([
                'status' => PhotoStatus::Ready,
                'hidden_at' => null,
                'hidden_by' => null,
                'hidden_reason' => null,
            ])->save();
        });
    }
}
