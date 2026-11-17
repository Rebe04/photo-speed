<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Payouts\CancelPayout;
use App\Actions\Payouts\GetPayouts;
use App\Actions\Payouts\MarkPayoutPaid;
use App\Actions\Payouts\PreparePayout;
use App\Actions\Payouts\ReleaseEventBalances;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PayPayoutRequest;
use App\Models\Event;
use App\Models\Payout;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Liquidaciones (docs/ESPECIFICACION.md §3.4, tarea 1.18), en dos pasos:
 * preparar el borrador, que fija el monto, y registrar la transferencia ya
 * hecha con su referencia.
 */
class PayoutController extends Controller
{
    public function index(GetPayouts $payouts): Response
    {
        Gate::authorize('viewAny', Payout::class);

        return Inertia::render('admin/finances/payouts', $payouts->handle());
    }

    public function store(Request $request, User $user, PreparePayout $prepare): RedirectResponse
    {
        Gate::authorize('create', [Payout::class, $user]);

        /** @var User $admin */
        $admin = $request->user();
        $prepare->handle($user, $admin);

        if ($admin->is($user)) {
            Log::notice('Super admin prepared their own payout.', ['user_id' => $admin->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payout prepared.')]);

        return to_route('admin.finances.beneficiaries.show', $user);
    }

    public function pay(PayPayoutRequest $request, Payout $payout, MarkPayoutPaid $markPaid): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $markPaid->handle($payout, $request->reference(), $request->paidAt(), $admin);

        if ($payout->beneficiary_id === $admin->id) {
            Log::notice('Super admin registered their own payout.', ['user_id' => $admin->id, 'payout_id' => $payout->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payout registered. We emailed :name.', ['name' => $payout->beneficiary->name])]);

        return to_route('admin.finances.beneficiaries.show', $payout->beneficiary_id);
    }

    public function releaseEvent(Request $request, Event $event, ReleaseEventBalances $release): RedirectResponse
    {
        Gate::authorize('releaseEvent', Payout::class);

        /** @var User $admin */
        $admin = $request->user();
        $released = $release->handle($event, $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Released :amount to settle. Prepare each payout in Finances.', [
            'amount' => '$'.number_format($released['amount'], 0, ',', '.'),
        ])]);

        return to_route('admin.sales.events.show', $event);
    }

    public function destroy(Payout $payout, CancelPayout $cancel): RedirectResponse
    {
        Gate::authorize('delete', $payout);

        $cancel->handle($payout);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payout cancelled.')]);

        return to_route('admin.finances.beneficiaries.show', $payout->beneficiary_id);
    }
}
