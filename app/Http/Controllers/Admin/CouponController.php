<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Coupons\CreateCoupon;
use App\Actions\Coupons\GetCoupons;
use App\Actions\Coupons\SendCoupon;
use App\Actions\Coupons\SetCouponActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCouponRequest;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Cupones (docs/ESPECIFICACION.md §3.5, tarea 1.27), solo el
 * superadmin: crearlos, ver sus usos y su costo, y desactivarlos.
 */
class CouponController extends Controller
{
    public function index(GetCoupons $getCoupons): Response
    {
        Gate::authorize('viewAny', Coupon::class);

        return Inertia::render('admin/coupons', $getCoupons->handle());
    }

    public function store(StoreCouponRequest $request, CreateCoupon $createCoupon): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $coupon = $createCoupon->handle($request->coupon(), $admin, $request->send());

        Inertia::flash('toast', ['type' => 'success', 'message' => $coupon->sent_at !== null
            ? __('Coupon :code created and sent to :email.', ['code' => $coupon->code, 'email' => $coupon->email])
            : __('Coupon :code created.', ['code' => $coupon->code])]);

        return to_route('admin.coupons.index');
    }

    /**
     * «Enviar» o «Reenviar» un código personal a su correo.
     */
    public function send(Request $request, Coupon $coupon, SendCoupon $sendCoupon): RedirectResponse
    {
        Gate::authorize('update', $coupon);

        /** @var User $admin */
        $admin = $request->user();
        $sendCoupon->handle($coupon, $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We sent coupon :code to :email.', ['code' => $coupon->code, 'email' => $coupon->email])]);

        return to_route('admin.coupons.index');
    }

    public function update(Request $request, Coupon $coupon, SetCouponActive $setActive): RedirectResponse
    {
        Gate::authorize('update', $coupon);

        $request->validate(['active' => ['required', 'boolean']]);

        /** @var User $admin */
        $admin = $request->user();
        $active = $request->boolean('active');
        $setActive->handle($coupon, $active, $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => $active
            ? __('Coupon :code enabled.', ['code' => $coupon->code])
            : __('Coupon :code disabled.', ['code' => $coupon->code])]);

        return to_route('admin.coupons.index');
    }
}
