<?php

namespace App\Actions\Orders;

use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Support\CartLine;
use App\Support\PackagePhotos;
use App\Support\PricedCart;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea la orden pendiente con el carrito ya validado y con precio
 * (PriceCart), de un solo evento (docs/ESPECIFICACION.md §7, tarea 1.13).
 * La pasarela la cobra en la 1.14.
 */
class CreateOrder
{
    public function __construct(private readonly ResolveBuyer $resolveBuyer) {}

    /**
     * @param  User|null  $user  la cuenta con sesión
     * @param  string|null  $email  el correo de quien compra sin sesión
     *
     * @throws ValidationException si las ventas cerraron, el carrito quedó vacío
     *                             o un paquete se quedó sin fotos.
     */
    public function handle(Event $event, PricedCart $cart, ?User $user, ?string $email): Order
    {
        if ($event->salesEnded()) {
            throw ValidationException::withMessages(['cart' => __('Sales for this event have ended.')]);
        }

        if ($cart->isEmpty()) {
            throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
        }

        // La cuenta va en la misma transacción: una orden que no se crea no
        // deja una cuenta.
        return DB::transaction(function () use ($event, $cart, $user, $email): Order {
            $buyer = $this->resolveBuyer->handle($user, $email);

            $order = Order::query()->create([
                'buyer_id' => $buyer->id,
                'buyer_email' => $buyer->email,
                'event_id' => $event->id,
                'status' => OrderStatus::Pending,
                'subtotal' => $cart->total(),
            ]);

            $items = $order->items()->createMany(array_map(fn (CartLine $line): array => [
                'type' => $line->type,
                'photo_id' => $line->photo?->id,
                'bib_number' => $line->bib,
                'face_person_id' => $line->person?->id,
                'price' => $line->price,
            ], $cart->lines));

            // Cada paquete guarda las fotos que cubre ahora, las que el
            // comprador vio: las conserva aunque después cambien sus
            // dorsales o sus caras (§3.3, 1.15c). Si entre el precio y aquí
            // se quedó sin fotos, no se vende: no hay paquetes vacíos.
            $items->where('type', OrderItemType::Package)->each(function (OrderItem $item) use ($event): void {
                $photos = PackagePhotos::query($event->id, $item->bib_number, $item->face_person_id)->pluck('id');

                if ($photos->isEmpty()) {
                    throw ValidationException::withMessages(['cart' => __('Your cart changed. Check it before confirming.')]);
                }

                $item->photos()->attach($photos);
            });

            return $order;
        });
    }
}
