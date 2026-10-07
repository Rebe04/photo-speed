<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Event;
use App\Models\User;

/**
 * Cada organizador aprobado maneja solo sus eventos. Publicar y borrar son
 * para borradores: un evento publicado no se despublica ni se borra.
 */
class EventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Organizer);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Organizer);
    }

    public function update(User $user, Event $event): bool
    {
        return $user->hasRole(Role::Organizer) && $event->organizer_id === $user->id;
    }

    public function publish(User $user, Event $event): bool
    {
        return $this->update($user, $event) && $event->isDraft();
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->update($user, $event) && $event->isDraft();
    }
}
