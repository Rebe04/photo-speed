<?php

namespace App\Actions\Photos;

use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use App\Support\EventPhoto;

/**
 * Props de resources/js/pages/admin/events/upload.tsx (1.38): los
 * fotógrafos aprobados del evento y, con uno elegido, su cupo y las fotos
 * que ya subió, como en su subidor (GetPhotoUploader). La ventana de subida
 * no cuenta para el superadmin; lo que el fotógrafo tiene que aceptar sí.
 */
class GetAdminPhotoUploader
{
    public function __construct(private GetPhotoUploader $uploader) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event, ?int $photographerId): array
    {
        $event->loadMissing('rules');

        $enrollments = EventPhotographer::query()
            ->where('event_id', $event->id)
            ->where('status', EnrollmentStatus::Approved)
            ->with('photographer:id,name,email', 'photographer.roles')
            ->get()
            // Como EventPolicy::uploadPhotos: quien ya no es fotógrafo no sube.
            ->filter(fn (EventPhotographer $enrollment): bool => $enrollment->photographer->hasRole(Role::Photographer))
            ->sortBy(fn (EventPhotographer $enrollment): string => mb_strtolower($enrollment->photographer->name))
            ->values();

        $selected = $enrollments->first(fn (EventPhotographer $enrollment): bool => $enrollment->user_id === $photographerId)?->photographer;
        $closesAt = $event->uploadClosesAt();

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'eventDate' => $event->event_date->toDateString(),
            ],
            'uploadClosesAt' => $closesAt?->toIso8601String(),
            'uploadClosed' => $closesAt !== null && $closesAt->isPast(),
            'photographers' => $enrollments->map(fn (EventPhotographer $enrollment): array => [
                'id' => $enrollment->user_id,
                'name' => $enrollment->photographer->name,
                'email' => $enrollment->photographer->email,
                'photos' => $enrollment->photos_count,
            ])->all(),
            'limits' => [
                'maxBytes' => EventPhoto::MAX_BYTES,
                'batchSize' => EventPhoto::BATCH_SIZE,
                'mimeTypes' => array_keys(EventPhoto::MIME_TYPES),
            ],
            'photographer' => $selected === null ? null : $this->photographer($event, $selected),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function photographer(Event $event, User $photographer): array
    {
        $uploader = $this->uploader->handle($event, $photographer);
        /** @var array{needsSharedDiscount: bool, needsSponsored: bool} $window */
        $window = $uploader['window'];

        return [
            'id' => $photographer->id,
            'name' => $photographer->name,
            // Sin aceptar el compartido o el modo del evento no se le suben
            // fotos: aceptarlos es del fotógrafo (§3.5 y §3.6).
            'blockedReason' => match (true) {
                $window['needsSharedDiscount'] => __('The photographer has to accept the shared discount of the event first.'),
                $window['needsSponsored'] => __('The photographer has to accept the new conditions of the event first.'),
                default => null,
            },
            'quota' => $uploader['quota'],
            'uploaded' => $uploader['uploaded'],
        ];
    }
}
