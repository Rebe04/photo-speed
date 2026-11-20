<?php

namespace App\Actions\Sponsorship;

use App\Enums\SponsorPackageStatus;
use App\Models\Event;
use App\Models\SponsorPackage;
use App\Models\User;
use App\Notifications\SponsorPackageReviewed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * El superadmin revisa el comprobante de la transferencia de un paquete de
 * fotos patrocinado (docs/ESPECIFICACION.md §3.6, tarea 1.28b):
 *
 * - Aprobado: se suma al cupo y, en borrador, el evento queda patrocinado.
 * - Rechazado, con un motivo: no cuenta. El organizador puede comprar otro.
 *
 * El organizador recibe un correo en los dos casos.
 */
class ReviewSponsorPackage
{
    /**
     * @throws ValidationException si el paquete no está en revisión o el
     *                             evento ya no puede tenerlo.
     */
    public function approve(SponsorPackage $package, User $admin): SponsorPackage
    {
        return $this->review($package, $admin, function (SponsorPackage $package, Event $event): void {
            // Un evento que se publicó como normal no pasa a patrocinado por un paquete.
            if (! $event->isDraft() && ! $event->sponsored) {
                throw ValidationException::withMessages(['package' => __('Only a draft event can become sponsored. Write to us if you need it.')]);
            }

            $package->forceFill(['status' => SponsorPackageStatus::Approved, 'approved_at' => now()]);

            if (! $event->sponsored) {
                $event->forceFill(['sponsored' => true])->save();
            }
        });
    }

    /**
     * @throws ValidationException si el paquete no está en revisión.
     */
    public function reject(SponsorPackage $package, User $admin, string $reason): SponsorPackage
    {
        return $this->review($package, $admin, function (SponsorPackage $package) use ($reason): void {
            $package->forceFill(['status' => SponsorPackageStatus::Rejected, 'rejection_reason' => $reason]);
        });
    }

    /**
     * @param  callable(SponsorPackage, Event): void  $decide
     */
    private function review(SponsorPackage $package, User $admin, callable $decide): SponsorPackage
    {
        $package = DB::transaction(function () use ($package, $admin, $decide): SponsorPackage {
            // El evento antes que el paquete, como al confirmar una foto.
            $event = Event::query()->lockForUpdate()->findOrFail($package->event_id);
            $package = SponsorPackage::query()->whereKey($package->id)->lockForUpdate()->firstOrFail();

            if ($package->status !== SponsorPackageStatus::InReview) {
                throw ValidationException::withMessages(['package' => __('This package was already reviewed.')]);
            }

            $decide($package, $event);
            $package->forceFill(['reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();

            Log::notice('Super admin reviewed a sponsor package.', [
                'admin_id' => $admin->id,
                'sponsor_package' => $package->id,
                'event' => $event->id,
                'status' => $package->status->value,
            ]);

            return $package;
        });

        $package->event->organizer->notify(new SponsorPackageReviewed($package));

        return $package;
    }
}
