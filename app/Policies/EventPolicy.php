<?php

namespace App\Policies;

use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Enums\SalesOpening;
use App\Models\Event;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Cada organizador aprobado maneja solo sus eventos. Publicar y borrar son
 * para borradores: un evento publicado no se despublica ni se borra.
 *
 * Los fotógrafos ven los eventos publicados para inscribirse; los borradores
 * no existen para ellos.
 */
class EventPolicy
{
    /**
     * Página pública del evento (1.12), también sin cuenta. Los borradores
     * no existen para el público.
     */
    public function view(?User $user, Event $event): Response
    {
        return $event->isDraft() ? Response::denyAsNotFound() : Response::allow();
    }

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

    /**
     * «Abrir ventas» (§3.1, 1.33): el organizador de su evento o el admin,
     * con el evento publicado, apertura programada o manual y las ventas
     * todavía cerradas. La programada también se puede abrir antes.
     */
    public function openSales(User $user, Event $event): bool
    {
        $event->loadMissing('rules');

        return ($this->update($user, $event) || $user->hasRole(Role::Admin))
            && ! $event->isDraft()
            && $event->salesOpening() !== SalesOpening::Immediate
            && ! $event->salesOpen();
    }

    /**
     * Invitar fotógrafos a su evento, aunque las inscripciones ya cerraron
     * (§4.2): solo el superadmin, para los eventos de PhotoSpeed del mismo día.
     */
    public function invitePhotographers(User $user, Event $event): bool
    {
        return $this->update($user, $event) && $user->isSuperAdmin();
    }

    /**
     * Sus cupones (§3.5, 1.27b): el del organizador y el compartido del
     * evento, desde que se publica. En el evento patrocinado no hay nada
     * que descontar: los competidores no pagan (§3.6).
     */
    public function manageCoupons(User $user, Event $event): bool
    {
        return $this->update($user, $event) && ! $event->isDraft() && ! $event->sponsored;
    }

    /**
     * El evento patrocinado (§3.6, 1.28): activar o quitar el modo y
     * registrar los paquetes que pagó el organizador. Solo el superadmin.
     */
    public function sponsor(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Comprar los paquetes de fotos de su evento patrocinado (§3.6, 1.28b):
     * el organizador de su evento. Cuándo puede lo dice SponsorPackageGuard.
     */
    public function buySponsorPackages(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    public function publish(User $user, Event $event): bool
    {
        return $this->update($user, $event) && $event->isDraft();
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->update($user, $event) && $event->isDraft();
    }

    /**
     * Identificar dorsales (1.11): el organizador en sus eventos y el admin
     * en cualquiera. El fotógrafo no, aunque las fotos sean suyas (§12,
     * decisión 16). Un borrador no tiene fotos, y un evento sin dorsales
     * (1.23) no tiene qué identificar: sus dorsales guardados se conservan
     * por si los vuelve a usar.
     */
    public function identifyBibs(User $user, Event $event): Response
    {
        if ($event->isDraft() || ! $event->uses_bibs) {
            return Response::denyAsNotFound();
        }

        $allowed = $user->hasRole(Role::Admin)
            || ($user->hasRole(Role::Organizer) && $event->organizer_id === $user->id);

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * Ver el evento como fotógrafo e inscribirse. Que pueda inscribirse de
     * verdad (verificado, a tiempo, con cupo) lo revisa EnrollPhotographer.
     */
    public function enroll(User $user, Event $event): Response
    {
        if ($event->isDraft()) {
            return Response::denyAsNotFound();
        }

        return $user->hasRole(Role::Photographer) ? Response::allow() : Response::deny();
    }

    /**
     * Subir fotos: solo los fotógrafos aprobados en el evento. Que la subida
     * esté abierta y quede cupo lo revisan CreatePhotoUploads y
     * ConfirmPhotoUpload.
     */
    public function uploadPhotos(User $user, Event $event): Response
    {
        if ($event->isDraft()) {
            return Response::denyAsNotFound();
        }

        $approved = $user->hasRole(Role::Photographer) && $event->enrollments()
            ->where('user_id', $user->id)
            ->where('status', EnrollmentStatus::Approved)
            ->exists();

        return $approved
            ? Response::allow()
            : Response::deny(__('Only photographers approved in this event can upload photos.'));
    }

    /**
     * Subir fotos a nombre de un fotógrafo aprobado del evento (1.38): solo
     * el superadmin, para el caso raro de unas fotos que el fotógrafo no
     * subió. Con el evento publicado o en venta; la ventana de subida no
     * cuenta. El cupo y lo que el fotógrafo tiene que aceptar sí, y los
     * revisan CreatePhotoUploads y ConfirmPhotoUpload. Sin fotógrafo, si
     * puede abrir el subidor del evento.
     */
    public function uploadPhotosFor(User $user, Event $event, ?User $photographer = null): Response
    {
        if ($event->isDraft()) {
            return Response::denyAsNotFound();
        }

        if (! $user->isSuperAdmin()) {
            return Response::deny();
        }

        if (! in_array($event->status, [EventStatus::Published, EventStatus::Selling], true)) {
            return Response::deny(__('This event is closed and does not receive photos.'));
        }

        if ($photographer !== null && $this->uploadPhotos($photographer, $event)->denied()) {
            return Response::deny(__('The photographer is not approved in this event.'));
        }

        return Response::allow();
    }

    /**
     * Ranking del evento (1.17): sus fotógrafos aprobados.
     */
    public function viewRanking(User $user, Event $event): Response
    {
        if ($event->isDraft()) {
            return Response::denyAsNotFound();
        }

        $approved = $user->hasRole(Role::Photographer) && $event->enrollments()
            ->where('user_id', $user->id)
            ->where('status', EnrollmentStatus::Approved)
            ->exists();

        return $approved ? Response::allow() : Response::deny();
    }

    /**
     * Ventas del evento (1.17): solo su organizador. Un borrador no vende.
     */
    public function viewSales(User $user, Event $event): Response
    {
        if (! $this->update($user, $event)) {
            return Response::deny();
        }

        return $event->isDraft() ? Response::denyAsNotFound() : Response::allow();
    }
}
