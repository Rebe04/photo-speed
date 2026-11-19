<?php

namespace App\Http\Controllers\PublicEvents;

use App\Actions\Orders\CreateOrder;
use App\Actions\Orders\PlaceManualOrder;
use App\Actions\Orders\PriceCart;
use App\Actions\PublicEvents\GetPublicEvent;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicEvents\CartRequest;
use App\Http\Requests\PublicEvents\CheckoutRequest;
use App\Http\Requests\PublicEvents\ManualOrderRequest;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use App\Policies\OrderPolicy;
use App\Support\CartLine;
use App\Support\GuestOrders;
use App\Support\OrderLine;
use App\Support\PricedCart;
use App\Support\SelfieMatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
    public function show(Request $request, Event $event, PriceCart $priceCart, GetPublicEvent $publicEvent): Response|RedirectResponse
    {
        Gate::authorize('view', $event);

        $items = $this->items($request, $event);

        if ($items === []) {
            return to_route('events.show', $event);
        }

        $cart = $this->price($request, $event, $items, $priceCart);

        return Inertia::render('public/checkout/show', [
            'event' => $publicEvent->summary($event),
            'lines' => array_map(fn (CartLine $line): array => OrderLine::fromCart($line, $event), $cart->lines),
            'removed' => $cart->removed,
            'total' => $cart->total(),
            'quote' => $cart->quote(),
            'buyerEmail' => $request->user()?->email,
        ]);
    }

    public function confirm(CheckoutRequest $request, Event $event, PriceCart $priceCart, CreateOrder $createOrder): RedirectResponse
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

        $cart = $this->price($request, $event, $items, $priceCart, prune: false);

        // Cambió desde el resumen: se muestra antes de cobrar otra cosa, con
        // lo que se quitó y por qué (el resumen lo saca de la sesión).
        if ($cart->quote() !== $request->quote()) {
            return to_route('events.checkout.show', $event)
                ->withErrors(['quote' => __('Your cart changed. Check it before confirming.')]);
        }

        $order = $createOrder->handle($event, $cart, $request->user(), $request->email());

        $request->session()->forget($this->sessionKey($event));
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

        $request->session()->forget($this->sessionKey($event));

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
        $cart = $priceCart->handle($event, $items, $match);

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

    private function sessionKey(Event $event): string
    {
        return "checkout.{$event->id}";
    }
}
