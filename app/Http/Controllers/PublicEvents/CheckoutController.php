<?php

namespace App\Http\Controllers\PublicEvents;

use App\Actions\Coupons\ValidateCoupon;
use App\Actions\Orders\CreateOrder;
use App\Actions\Orders\PlaceManualOrder;
use App\Actions\Orders\PriceCart;
use App\Actions\PublicEvents\GetPublicEvent;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicEvents\CartRequest;
use App\Http\Requests\PublicEvents\CheckoutRequest;
use App\Http\Requests\PublicEvents\CouponRequest;
use App\Http\Requests\PublicEvents\ManualOrderRequest;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use App\Policies\OrderPolicy;
use App\Support\BibFaceChoices;
use App\Support\CartLine;
use App\Support\GuestOrders;
use App\Support\OrderLine;
use App\Support\PricedCart;
use App\Support\SelfieMatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Del carrito a la orden (docs/ESPECIFICACION.md §4.3, tarea 1.13), con
 * cuenta o sin ella. El carrito del navegador llega una vez y queda en la
 * sesión; el resumen y la orden lo validan y le ponen precio en el servidor.
 */
class CheckoutController extends Controller
{
    /** Minutos en los que una segunda confirmación lleva a la orden recién creada. */
    public const int DOUBLE_CLICK_MINUTES = 5;

    /**
     * «Ir a pagar»: el carrito del navegador pasa a la sesión.
     */
    public function store(CartRequest $request, Event $event): RedirectResponse
    {
        $request->session()->put($this->sessionKey($event), $request->items());

        return to_route('events.checkout.show', $event);
    }

    /**
     * El resumen, con los precios del servidor y lo que se quitó.
     */
    public function show(Request $request, Event $event, PriceCart $priceCart, GetPublicEvent $publicEvent, ValidateCoupon $validateCoupon): Response|RedirectResponse
    {
        Gate::authorize('view', $event);

        $items = $this->items($request, $event);

        if ($items === []) {
            return to_route('events.show', $event);
        }

        $cart = $this->price($request, $event, $items, $priceCart);
        $notice = null;

        try {
            $coupon = $this->coupon($request, $event, $validateCoupon);
        } catch (ValidationException $exception) {
            // Dejó de servir desde que se aplicó: sale del resumen, con el motivo.
            $request->session()->forget($this->couponKey($event));
            $coupon = null;
            $notice = $exception->validator->errors()->first('coupon');
        }

        $discount = $coupon?->discountForCart($cart->prices(), $event) ?? 0;

        // El del organizador sin nada que descontar en esta compra (su tope
        // por orden, 1.27b): no se aplica, para no mostrar un descuento de $0.
        if ($coupon !== null && $discount === 0) {
            $request->session()->forget($this->couponKey($event));
            $coupon = null;
            $notice = __('That code has no discount for this purchase.');
        }

        return Inertia::render('public/checkout/show', [
            'event' => $publicEvent->summary($event),
            'lines' => array_map(fn (CartLine $line): array => OrderLine::fromCart($line, $event), $cart->lines),
            'removed' => $cart->removed,
            // La suma de los precios; con un cupón se cobra menos su descuento.
            'total' => $cart->total(),
            'coupon' => $coupon === null ? null : [
                'code' => $coupon->code,
                'discount' => $discount,
                'personal' => $coupon->isPersonal(),
            ],
            'couponNotice' => $notice,
            'quote' => $this->quote($cart, $coupon, $event),
            // La orden manual no lleva cupón (§3.5): confirma el carrito solo.
            'cartQuote' => $cart->quote(),
            'buyerEmail' => $request->user()?->email,
        ]);
    }

    /**
     * «¿Tienes un código?» (§3.5, 1.27): si sirve, queda en la sesión y el
     * resumen lo descuenta. Lleva límite de intentos (`throttle:coupon`).
     */
    public function applyCoupon(CouponRequest $request, Event $event, ValidateCoupon $validateCoupon): RedirectResponse
    {
        $coupon = $validateCoupon->handle($request->code(), $event, $request->user());
        $request->session()->put($this->couponKey($event), $coupon->code);

        return to_route('events.checkout.show', $event);
    }

    public function removeCoupon(Request $request, Event $event): RedirectResponse
    {
        $request->session()->forget($this->couponKey($event));

        return to_route('events.checkout.show', $event);
    }

    public function confirm(CheckoutRequest $request, Event $event, PriceCart $priceCart, CreateOrder $createOrder, ValidateCoupon $validateCoupon): RedirectResponse
    {
        $items = $this->items($request, $event);

        if ($items === []) {
            // Un doble clic: la primera confirmación ya creó la orden.
            $created = $this->recentOrder($request, $event);

            if ($created !== null) {
                return to_route('orders.show', $created);
            }

            // La sesión venció: el carrito del navegador se conserva.
            return to_route('events.show', $event)->withErrors(['cart' => __('Your cart is empty.')]);
        }

        try {
            $coupon = $this->coupon($request, $event, $validateCoupon);
        } catch (ValidationException $exception) {
            // Dejó de servir desde el resumen: no se cobra otro total sin mostrarlo.
            $request->session()->forget($this->couponKey($event));

            return to_route('events.checkout.show', $event)->withErrors($exception->errors());
        }

        $cart = $this->price($request, $event, $items, $priceCart, prune: false);

        // Cambió desde el resumen: se muestra antes de cobrar otra cosa, con
        // lo que se quitó y por qué (el resumen lo saca de la sesión).
        if ($this->quote($cart, $coupon, $event) !== $request->quote()) {
            return to_route('events.checkout.show', $event)
                ->withErrors(['quote' => __('Your cart changed. Check it before confirming.')]);
        }

        // El código personal y los usos por cuenta se revisan aquí, con el
        // correo del comprador (CreateOrder).
        $order = $createOrder->handle($event, $cart, $request->user(), $request->email(), $coupon);

        $request->session()->forget([$this->sessionKey($event), $this->couponKey($event)]);
        GuestOrders::remember($request, $order);

        return to_route('orders.show', $order);
    }

    /**
     * Orden manual del superadmin (PlaceManualOrder): el comprador le pagó
     * fuera de la pasarela. Lleva al detalle de la orden en Ventas.
     */
    public function manual(ManualOrderRequest $request, Event $event, PriceCart $priceCart, PlaceManualOrder $placeManualOrder): RedirectResponse
    {
        $items = $this->items($request, $event);

        if ($items === []) {
            return to_route('events.show', $event)->withErrors(['cart' => __('Your cart is empty.')]);
        }

        $cart = $this->price($request, $event, $items, $priceCart, prune: false);

        if ($cart->quote() !== $request->string('quote')->toString()) {
            return to_route('events.checkout.show', $event)
                ->withErrors(['quote' => __('Your cart changed. Check it before confirming.')]);
        }

        /** @var User $admin */
        $admin = $request->user();
        $order = $placeManualOrder->handle(
            $event,
            $cart,
            $request->string('email')->toString(),
            $request->paymentMethod(),
            $request->input('reference'),
            $request->integer('amount'),
            $admin,
        );

        $request->session()->forget([$this->sessionKey($event), $this->couponKey($event)]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Manual order registered. We emailed the buyer their photos.')]);

        return to_route('admin.orders.show', $order);
    }

    /**
     * La orden que esta sesión acaba de crear en el evento, si sigue pendiente.
     */
    private function recentOrder(Request $request, Event $event): ?Order
    {
        $created = (array) $request->session()->get(OrderPolicy::SESSION_KEY, []);
        $last = end($created);

        if (! is_int($last)) {
            return null;
        }

        return Order::query()
            ->whereKey($last)
            ->where('event_id', $event->id)
            ->where('status', OrderStatus::Pending)
            ->where('created_at', '>=', now()->subMinutes(self::DOUBLE_CLICK_MINUTES))
            ->first();
    }

    /**
     * Valida el carrito de la sesión. En el resumen, lo que se quitó sale de
     * la sesión: el comprador ve el motivo una vez.
     *
     * @param  list<array{id: string, type: string, photo: int|null, bib: string|null, person: int|null}>  $items
     */
    private function price(Request $request, Event $event, array $items, PriceCart $priceCart, bool $prune = true): PricedCart
    {
        $match = SelfieMatch::fromSession($request->session()->get(SelfieMatch::sessionKey($event->id)));
        $choices = BibFaceChoices::fromSession($request->session()->get(BibFaceChoices::sessionKey($event->id)));
        $cart = $priceCart->handle($event, $items, $match, choices: $choices);

        if (! $prune) {
            return $cart;
        }

        $kept = array_map(fn (CartLine $line): string => $line->id, $cart->lines);
        $request->session()->put($this->sessionKey($event), array_values(array_filter(
            $items,
            fn (array $item): bool => in_array($item['id'], $kept, true),
        )));

        return $cart;
    }

    /**
     * @return list<array{id: string, type: string, photo: int|null, bib: string|null, person: int|null}>
     */
    private function items(Request $request, Event $event): array
    {
        $items = $request->session()->get($this->sessionKey($event));

        /** @var list<array{id: string, type: string, photo: int|null, bib: string|null, person: int|null}> */
        return is_array($items) ? array_values($items) : [];
    }

    /**
     * El cupón aplicado en el resumen, revisado otra vez: con sesión, también
     * el correo y los usos de la cuenta.
     *
     * @throws ValidationException si dejó de servir
     */
    private function coupon(Request $request, Event $event, ValidateCoupon $validateCoupon): ?Coupon
    {
        $code = $request->session()->get($this->couponKey($event));

        return is_string($code) ? $validateCoupon->handle($code, $event, $request->user()) : null;
    }

    /**
     * El resumen que se confirma: el carrito y, si hay, el código y su
     * descuento. Sin cupón es el del carrito (PricedCart::quote()).
     */
    private function quote(PricedCart $cart, ?Coupon $coupon, Event $event): string
    {
        if ($coupon === null) {
            return $cart->quote();
        }

        return hash('sha256', $cart->quote().'|'.$coupon->code.'='.$coupon->discountForCart($cart->prices(), $event));
    }

    private function sessionKey(Event $event): string
    {
        return "checkout.{$event->id}";
    }

    /**
     * Fuera de `checkout.{id}`, que es la lista del carrito.
     */
    private function couponKey(Event $event): string
    {
        return "checkout_coupon.{$event->id}";
    }
}
