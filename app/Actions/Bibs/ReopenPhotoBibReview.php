<?php

namespace App\Actions\Bibs;

use App\Actions\Bibs\Concerns\LocksReadyPhoto;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;

/**
 * Deshacer «sin dorsal visible»: la foto vuelve a las pendientes
 * (docs/ESPECIFICACION.md §5, tarea 1.11).
 */
class ReopenPhotoBibReview
{
    use LocksReadyPhoto;

    public function handle(Photo $photo): void
    {
        DB::transaction(function () use ($photo): void {
            $this->clearWithoutBibMark($this->lockReadyPhoto($photo));
        });

        $this->reidentifyByFace($photo);
    }
}
