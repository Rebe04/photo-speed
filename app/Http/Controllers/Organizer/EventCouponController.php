<?php

namespace App\Http\Controllers\Organizer;

use App\Actions\Coupons\CreateCoupon;
use App\Actions\Coupons\GetEventCoupons;
use App\Actions\Coupons\SetCouponActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreEventCouponRequest;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Los cupones del organizador en su evento (docs/ESPECIFICACION.md §3.5,
 * tarea 1.27b): el suyo y el compartido del evento. Crearlos, ver sus usos
 * y lo que le costaron, y desactivarlos.
 */
class EventCouponController extends Controller
{
    public function index(Event $event, GetEventCoupons $coupons): Response
    {
        Gate::authorize('manageCoupons', $event);

        return Inertia::render('organizer/events/coupons', $coupons->handle($event));
    }

    public function store(StoreEventCouponRequest $request, Event $event, CreateCoupon $createCoupon): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $coupon = $createCoupon->handle($request->coupon(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Coupon :code created.', ['code' => $coupon->code])]);

        return to_route('organizer.events.coupons.index', $event);
    }

    public function update(Request $request, Event $event, Coupon $coupon, SetCouponActive $setActive): RedirectResponse
    {
        Gate::authorize('manageCoupons', $event);
        abort_unless($coupon->event_id === $event->id && $coupon->funding->isOrganizers(), 404);
        Gate::authorize('update', $coupon);

        $request->validate(['active' => ['required', 'boolean']]);

        /** @var User $user */
        $user = $request->user();
        $active = $request->boolean('active');
        $setActive->handle($coupon, $active, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => $active
            ? __('Coupon :code enabled.', ['code' => $coupon->code])
            : __('Coupon :code disabled.', ['code' => $coupon->code])]);

        return to_route('organizer.events.coupons.index', $event);
    }
}
