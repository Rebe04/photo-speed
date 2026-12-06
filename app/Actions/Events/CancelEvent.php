<?php

namespace App\Actions\Events;

use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use App\Notifications\EventCancelled;
use App\Support\EventCover;
use App\Support\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * El superadmin cancela un evento publicado que el organizador canceló
 * (docs/ESPECIFICACION.md §4.1, tarea 1.41), con un motivo:
 *
 * - **Sin fotos, órdenes ni paquetes patrocinados** se borra del todo: sus
 *   reglas y sus inscripciones (en cascada), sus cupones, que nadie usó, y
 *   su portada. Sin fotos no hay caras ni colección de Rekognition.
 * - **Si ya tiene alguno** no se puede borrar sin perder las compras y el
 *   libro: queda `cancelled`. Sale de la página pública y deja de vender;
 *   quien compró conserva sus fotos y lo vendido sigue contando.
 *
 * En los dos casos se avisa a los fotógrafos inscritos (aprobados o
 * pendientes) y queda en el log. No tiene vuelta atrás.
 */
class CancelEvent
{
    /**
     * @return bool true si se borró; false si quedó cancelado
     *
     * @throws ValidationException si es un borrador o ya estaba cancelado.
     */
    public function handle(Event $event, User $admin, string $reason): bool
    {
        $coverDirectory = EventCover::directory($event);

        $deleted = DB::transaction(function () use ($event, $admin, $reason): bool {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);

            if ($event->isDraft() || $event->isCancelled()) {
                throw ValidationException::withMessages(['reason' => __('This event can no longer be cancelled.')]);
            }

            $counts = self::counts($event);
            $deletable = self::deletable($counts);

            // El organizador lo canceló: no necesita el aviso.
            $photographers = EventPhotographer::query()
                ->whereBelongsTo($event)
                ->whereIn('status', [EnrollmentStatus::Approved, EnrollmentStatus::Pending])
                ->where('user_id', '!=', $event->organizer_id)
                ->with('photographer')
                ->get()
                ->pluck('photographer');

            Notification::send($photographers, new EventCancelled($event->name, $event->event_date));

            if ($deletable) {
                Coupon::query()->whereBelongsTo($event)->delete();
                $event->delete();
            } else {
                $event->forceFill([
                    'status' => EventStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancelled_by' => $admin->id,
                    'cancellation_reason' => $reason,
                ])->save();
            }

            Log::notice($deletable ? 'Super admin deleted a published event.' : 'Super admin cancelled an event.', [
                'admin_id' => $admin->id,
                'event_id' => $event->id,
                'event' => $event->name,
                'organizer_id' => $event->organizer_id,
                'reason' => $reason,
                'photographers_notified' => $photographers->count(),
                ...$counts,
            ]);

            return $deletable;
        });

        // Fuera de la transacción: si se deshace, la portada sigue ahí.
        if ($deleted) {
            Media::disk()->deleteDirectory($coverDirectory);
        }

        return $deleted;
    }

    /**
     * Lo que impide borrarlo, y los cupones que se borran con él.
     *
     * @return array{photos: int, orders: int, sponsor_packages: int, coupons: int}
     */
    public static function counts(Event $event): array
    {
        return [
            'photos' => $event->photos()->count(),
            'orders' => $event->orders()->count(),
            'sponsor_packages' => $event->sponsorPackages()->count(),
            'coupons' => Coupon::query()->whereBelongsTo($event)->count(),
        ];
    }

    /**
     * Si se borra del todo: sin fotos, órdenes (de cualquier estado: las
     * llaves foráneas lo impiden) ni paquetes patrocinados, que tienen pagos.
     *
     * @param  array{photos: int, orders: int, sponsor_packages: int, coupons: int}  $counts
     */
    public static function deletable(array $counts): bool
    {
        return $counts['photos'] === 0 && $counts['orders'] === 0 && $counts['sponsor_packages'] === 0;
    }
}
