<?php

namespace App\Actions\Purchases;

use App\Enums\DownloadSource;
use App\Enums\Role;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * El admin o el organizador baja una foto de una orden pagada para
 * entregársela al comprador por otro medio, como WhatsApp (tarea 1.30).
 * Quien la pide ya pasó por OrderPolicy::deliverPhoto.
 *
 * Es la misma descarga del comprador (DownloadPhoto): cuenta como
 * descargada, así que la orden ya no se puede deshacer (retracto, 1.19c).
 * Queda en el log quién la bajó, y en la orden como entregada por el
 * equipo, no por el comprador (DownloadSource::Staff).
 */
class DeliverPhoto
{
    public function __construct(private DownloadPhoto $download) {}

    public function handle(Order $order, Photo $photo, User $staff): string
    {
        $url = $this->download->handle($photo, $order->buyer_id, DownloadSource::Staff);

        Log::notice('Staff downloaded a purchased photo to deliver it.', [
            'staff_id' => $staff->id,
            'role' => $staff->hasRole(Role::Admin) ? 'admin' : 'organizer',
            'order_id' => $order->id,
            'photo_id' => $photo->id,
        ]);

        return $url;
    }
}
