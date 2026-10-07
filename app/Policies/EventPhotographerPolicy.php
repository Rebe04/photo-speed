<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\EventPhotographer;
use App\Models\User;

/**
 * El organizador del evento decide sobre las inscripciones, menos la suya:
 * nadie revisa su propia solicitud. Cada fotógrafo se retira solo a sí mismo.
 */
class EventPhotographerPolicy
{
    public function review(User $user, EventPhotographer $enrollment): bool
    {
        return $user->hasRole(Role::Organizer)
            && $enrollment->event->organizer_id === $user->id
            && $enrollment->user_id !== $user->id;
    }

    public function delete(User $user, EventPhotographer $enrollment): bool
    {
        return $enrollment->user_id === $user->id;
    }
}
