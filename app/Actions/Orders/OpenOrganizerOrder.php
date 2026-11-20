<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use App\Support\OrganizerOrders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * El organizador abre una orden pagada de su evento para entregarle sus
 * fotos al comprador, por ejemplo por WhatsApp (tarea 1.30). Necesita el
 * número de la orden y el correo del comprador, los dos datos que le da el
 * cliente: los números van seguidos, y con solo el número podría recorrerlos
 * y saber qué compró cada persona (§12, decisión 22).
 *
 * Vale el correo con que se compró o el que tiene hoy la cuenta (1.26). La
 * orden queda abierta solo en su sesión (OrganizerOrders).
 */
class OpenOrganizerOrder
{
    public function handle(Request $request, Event $event, User $organizer, int $orderId, string $email): Order
    {
        $order = Order::query()
            ->whereKey($orderId)
            ->where('event_id', $event->id)
            ->where('status', OrderStatus::Paid)
            ->where(fn (Builder $query) => $query
                ->whereRaw('lower(buyer_email) = ?', [$email])
                ->orWhereHas('buyer', fn (Builder $buyer) => $buyer->whereRaw('lower(email) = ?', [$email])))
            ->first();

        if ($order === null) {
            throw ValidationException::withMessages([
                'order' => __('There is no paid order of this event with that number and email.'),
            ]);
        }

        OrganizerOrders::remember($request, $order);

        Log::notice('Organizer opened an order to deliver its photos.', [
            'organizer_id' => $organizer->id,
            'event_id' => $event->id,
            'order_id' => $order->id,
        ]);

        return $order;
    }
}
