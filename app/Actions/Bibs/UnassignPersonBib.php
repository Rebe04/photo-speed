<?php

namespace App\Actions\Bibs;

use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\Event;
use App\Models\FacePerson;

/**
 * Deshacer la asignación a mano del dorsal de una persona (tarea 1.35): la
 * identificación por cara vuelve a decidir su dorsal con lo que se leyó.
 * Lo que ya compró alguien sigue siendo suyo (§3.3).
 */
class UnassignPersonBib
{
    public function handle(Event $event, FacePerson $person): FacePerson
    {
        $person->forceFill([
            'assigned_bib_number' => null,
            'bib_assigned_by' => null,
            'bib_assigned_at' => null,
        ])->save();

        IdentifyBibsByFaceJob::request($event->id);

        return $person;
    }
}
