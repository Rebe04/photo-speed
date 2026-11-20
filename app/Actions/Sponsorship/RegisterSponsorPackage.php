<?php

namespace App\Actions\Sponsorship;

use App\Enums\SponsorPackageSource;
use App\Enums\SponsorPackageStatus;
use App\Enums\SponsorPaymentMethod;
use App\Models\Event;
use App\Models\SponsorPackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * El superadmin registra un paquete prepagado de fotos de un evento
 * patrocinado (docs/ESPECIFICACION.md §3.6, tarea 1.28): el organizador le
 * pagó a la plataforma fuera de la pasarela, como la orden manual, o lo
 * acordaron sin pago (1.28b). El monto es el del trato con el organizador,
 * y el paquete queda aprobado de una vez. Cada paquete agranda el cupo del
 * evento, también después de publicarlo: no cambia las condiciones de los
 * fotógrafos.
 */
class RegisterSponsorPackage
{
    /**
     * @throws ValidationException si el evento no es patrocinado.
     */
    public function handle(Event $event, int $photos, int $amount, SponsorPaymentMethod $method, ?string $reference, User $admin): SponsorPackage
    {
        return DB::transaction(function () use ($event, $photos, $amount, $method, $reference, $admin): SponsorPackage {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);

            if (! $event->sponsored) {
                throw ValidationException::withMessages(['photos' => __('Only a sponsored event has photo packages.')]);
            }

            $package = new SponsorPackage([
                'photos' => $photos,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
            ]);
            $package->event_id = $event->id;
            $package->status = SponsorPackageStatus::Approved;
            $package->source = SponsorPackageSource::Admin;
            $package->approved_at = now();
            $package->created_by = $admin->id;
            $package->save();

            Log::notice('Super admin registered a sponsor package.', [
                'admin_id' => $admin->id,
                'event' => $event->id,
                'photos' => $photos,
                'amount' => $amount,
                'method' => $method->value,
            ]);

            return $package;
        });
    }
}
