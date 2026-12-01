<?php

namespace App\Actions\Orders;

use App\Actions\Coupons\ValidateCoupon;
use App\Actions\Payments\PayFreeOrder;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Support\CartLine;
use App\Support\PackagePhotos;
use App\Support\PricedCart;
use App\Support\Revenue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea la orden pendiente con el carrito ya validado y con precio
 * (PriceCart), de un solo evento (docs/ESPECIFICACION.md §7, tarea 1.13).
 * La pasarela la cobra en la 1.14.
 *
 * Con un cupón (§3.5, 1.27), el descuento es sobre el total: queda en la
 * orden y repartido entre sus ítems según su precio, y `subtotal` es lo que
 * se cobra. El cupón se revisa otra vez aquí, bloqueado, ya con la cuenta
 * del comprador: su correo (código personal) y sus usos. La orden pendiente
 * aparta un uso mientras no vence. Si el total queda en $0, la orden queda
 * pagada sin pasar por la pasarela (PayFreeOrder). Los del organizador
 * tienen además un tope por orden (Coupon::capFor, 1.27b).
 */
class CreateOrder
{
    public function __construct(
        private readonly ResolveBuyer $resolveBuyer,
        private readonly ValidateCoupon $validateCoupon,
        private readonly PayFreeOrder $payFreeOrder,
    ) {}

    /**
     * @param  User|null  $user  la cuenta con sesión
     * @param  string|null  $email  el correo de quien compra sin sesión
     *
     * @throws ValidationException si las ventas cerraron, el carrito quedó vacío,
     *                             un paquete se quedó sin fotos o el cupón ya no sirve.
     */
    public function handle(Event $event, PricedCart $cart, ?User $user, ?string $email, ?Coupon $coupon = null): Order
    {
        if ($event->salesEnded()) {
            throw ValidationException::withMessages(['cart' => __('Sales for this event have ended.')]);
        }

        // Antes de abrir las ventas solo se vende el paquete en preventa
        // (1.33), también en la orden manual del admin. PriceCart ya quitó
        // lo demás; esto cubre que la apertura cambie entre el resumen y aquí.
        if (! $event->salesOpen()
            && (! $event->isPresaleOpen() || array_any($cart->lines, fn (CartLine $line): bool => $line->type !== OrderItemType::Package))) {
            throw ValidationException::withMessages(['cart' => __('Sales for this event have not opened yet.')]);
        }

        if ($cart->isEmpty()) {
            throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
        }

        // La cuenta va en la misma transacción: una orden que no se crea no
        // deja una cuenta.
        return DB::transaction(function () use ($event, $cart, $user, $email, $coupon): Order {
            $buyer = $this->resolveBuyer->handle($user, $email);
            $discount = 0;

            if ($coupon !== null) {
                // Bloqueado: dos órdenes a la vez no se llevan el último uso.
                $coupon = Coupon::query()->whereKey($coupon->id)->lockForUpdate()->firstOrFail();
                $this->validateCoupon->check($coupon, $event, $buyer);
                $discount = $coupon->discountForCart($cart->prices(), $event);
            }

            $order = Order::query()->create([
                'buyer_id' => $buyer->id,
                'buyer_email' => $buyer->email,
                'event_id' => $event->id,
                'coupon_id' => $coupon?->id,
                'status' => OrderStatus::Pending,
                'subtotal' => $cart->total() - $discount,
                'discount' => $discount,
            ]);

            $discounts = Revenue::allocateDiscount($cart->prices(), $discount);

            $items = $order->items()->createMany(array_map(fn (CartLine $line, int $index): array => [
                'type' => $line->type,
                'photo_id' => $line->photo?->id,
                'bib_number' => $line->bib,
                'face_person_id' => $line->person?->id,
                'price' => $line->price,
                'discount' => $discounts[$index],
            ], $cart->lines, array_keys($cart->lines)));

            // Cada paquete guarda las fotos que cubre ahora, las que el
            // comprador vio: las conserva aunque después cambien sus
            // dorsales o sus caras (§3.3, 1.15c). Si entre el precio y aquí
            // se quedó sin fotos, o con menos que el mínimo (1.40), no se
            // vende: no hay paquetes vacíos.
            $minimum = $event->packageMinPhotosAt();

            $items->where('type', OrderItemType::Package)->each(function (OrderItem $item) use ($event, $minimum): void {
                $photos = PackagePhotos::query($event->id, $item->bib_number, $item->face_person_id)->pluck('id');

                if ($photos->isEmpty() || $photos->count() < $minimum) {
                    throw ValidationException::withMessages(['cart' => __('Your cart changed. Check it before confirming.')]);
                }

                $item->photos()->attach($photos);
            });

            if ($order->subtotal === 0) {
                $this->payFreeOrder->handle($order);
            }

            return $order;
        });
    }
}
