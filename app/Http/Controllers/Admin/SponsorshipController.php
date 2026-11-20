<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Sponsorship\GetSponsoredEvents;
use App\Actions\Sponsorship\RegisterSponsorPackage;
use App\Actions\Sponsorship\ReviewSponsorPackage;
use App\Actions\Sponsorship\SetEventSponsored;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SetEventSponsoredRequest;
use App\Http\Requests\Admin\StoreSponsorPackageRequest;
use App\Models\Event;
use App\Models\SponsorPackage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Patrocinados (docs/ESPECIFICACION.md §3.6, tarea 1.28): el
 * superadmin activa o quita el modo patrocinado de un evento y registra los
 * paquetes de fotos que pagó el organizador.
 */
class SponsorshipController extends Controller
{
    public function index(Request $request, GetSponsoredEvents $events): Response
    {
        Gate::authorize('sponsor', Event::class);

        return Inertia::render('admin/sponsored', $events->handle(trim($request->string('q')->limit(100, '')->toString())));
    }

    public function update(SetEventSponsoredRequest $request, Event $event, SetEventSponsored $setSponsored): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $event = $setSponsored->handle($event, $request->boolean('sponsored'), $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => $event->sponsored
            ? __('The event is sponsored now.')
            : __('The event is no longer sponsored.')]);

        return to_route('admin.sponsored.index');
    }

    public function storePackage(StoreSponsorPackageRequest $request, Event $event, RegisterSponsorPackage $register): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $register->handle(
            $event,
            $request->integer('photos'),
            $request->integer('amount'),
            $request->paymentMethod(),
            $request->input('reference'),
            $admin,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Package registered.')]);

        return to_route('admin.sponsored.index');
    }

    public function approve(Request $request, SponsorPackage $package, ReviewSponsorPackage $review): RedirectResponse
    {
        Gate::authorize('sponsor', Event::class);

        /** @var User $admin */
        $admin = $request->user();

        $review->approve($package, $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Package approved. We emailed the organizer.')]);

        return to_route('admin.sponsored.index');
    }

    public function reject(Request $request, SponsorPackage $package, ReviewSponsorPackage $review): RedirectResponse
    {
        Gate::authorize('sponsor', Event::class);

        $reason = $request->validate(['reason' => ['required', 'string', 'max:300']])['reason'];

        /** @var User $admin */
        $admin = $request->user();

        $review->reject($package, $admin, trim($reason));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Package rejected. We emailed the organizer.')]);

        return to_route('admin.sponsored.index');
    }
}
