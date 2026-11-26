<?php

namespace App\Actions\Enrollments;

use App\Actions\Admin\VerifyPhotographer;
use App\Enums\EnrollmentStatus;
use App\Models\Event;
use App\Models\PhotoDownload;
use App\Models\User;
use App\Support\EventCover;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de resources/js/pages/photographer/events/show.tsx: lo que el
 * fotógrafo necesita saber antes de inscribirse (fechas, cupos, reparto e
 * instrucciones), su inscripción y, si no está verificado, qué le falta.
 */
class GetPhotographerEvent
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event, User $photographer): array
    {
        $event->loadMissing(['sport', 'rules', 'organizer.organizerProfile']);
        $rules = $event->rules;
        $enrollment = $event->enrollments()->where('user_id', $photographer->id)->first();
        $profile = $photographer->photographerProfile;
        $isOpen = $event->isOpenForEnrollment();

        return [
            'event' => [
                'id' => $event->id,
                'slug' => $event->slug,
                'name' => $event->name,
                'sport' => $event->sport->name,
                'eventDate' => $event->event_date->toDateString(),
                'city' => $event->city,
                'venue' => $event->venue,
                'organizer' => $event->organizer->organizerProfile->organization_name ?? $event->organizer->name,
                'cover' => EventCover::picture($event),
                // Patrocinado: los competidores descargan gratis y él cobra
                // por fuera, con el organizador (§3.6, 1.28).
                'sponsored' => $event->sponsored,
            ],
            'rules' => $rules === null ? null : [
                'photoPrice' => $rules->photo_price,
                'packagePrice' => $rules->package_price,
                'presalePackagePrice' => $rules->presale_package_price,
                'presaleEndsAt' => $event->presaleEndsAt()?->toIso8601String(),
                'platformFeeBps' => $event->platformFeeBps(),
                'organizerFeeBps' => $rules->organizer_fee_bps,
                // El compartido del evento máximo (§3.5, 1.27b); null: sin él.
                'maxSharedDiscountBps' => $rules->max_shared_discount_bps,
                'enrollmentMode' => $rules->enrollment_mode->value,
                'maxPhotographers' => $rules->max_photographers,
                'maxPhotosPerPhotographer' => $rules->max_photos_per_photographer,
                // ISO 8601: el día y, si el organizador la fijó, la hora (1.32).
                'uploadDeadline' => $rules->upload_deadline->toIso8601String(),
                'guidelines' => $rules->guidelines,
            ],
            'enrollment' => [
                'closesAt' => $event->enrollmentClosesAt()?->toIso8601String(),
                'isOpen' => $isOpen,
                'spotsLeft' => $event->photographerSpotsLeft(),
                'isOwnEvent' => $event->organizer_id === $photographer->id,
                'status' => $enrollment?->status->value,
                'rejectionReason' => $enrollment?->rejection_reason,
                // El máximo que aceptó, y si le falta aceptar el actual para subir fotos.
                'sharedDiscountBps' => $enrollment?->shared_discount_bps,
                'needsSharedDiscount' => $enrollment !== null
                    && $enrollment->status !== EnrollmentStatus::Rejected
                    && $enrollment->setRelation('event', $event)->needsSharedDiscountAcceptance(),
                // El superadmin cambió el modo después de que se inscribió.
                'needsSponsored' => $enrollment !== null
                    && $enrollment->status !== EnrollmentStatus::Rejected
                    && $enrollment->setRelation('event', $event)->needsSponsoredAcceptance(),
                // En el patrocinado, las descargas de sus fotos en vez de ventas.
                'downloads' => $enrollment !== null && $event->sponsored
                    ? PhotoDownload::query()->whereHas('photo', fn (Builder $photos) => $photos
                        ->where('event_id', $event->id)
                        ->where('photographer_id', $photographer->id))->count()
                    : null,
                'canWithdraw' => $enrollment !== null
                    && $photographer->can('delete', $enrollment)
                    && $isOpen
                    && $enrollment->photos_count === 0
                    && $enrollment->status !== EnrollmentStatus::Rejected,
            ],
            // Lo que pide el admin para verificar (VerifyPhotographer::isReady).
            'verification' => [
                'verified' => $photographer->isVerifiedPhotographer(),
                'hasProfile' => $profile !== null,
                'hasIdentity' => $photographer->hasIdentityDocument(),
                'hasPayoutAccount' => $photographer->payoutAccount()->exists(),
                'ready' => $profile !== null && VerifyPhotographer::isReady($profile),
                // La envió a revisión (1.3b).
                'submitted' => $profile !== null && $profile->isSubmitted(),
            ],
        ];
    }
}
