<?php

namespace App\Actions\Sports;

use App\Models\Sport;

/**
 * Renombra o activa/desactiva un deporte. Desactivarlo solo lo saca de la
 * lista al crear eventos; los que ya lo usan lo conservan.
 */
class UpdateSport
{
    /**
     * @param  array{name: string, is_active: bool}  $data
     */
    public function handle(Sport $sport, array $data): Sport
    {
        $sport->update($data);

        return $sport;
    }
}
