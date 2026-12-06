<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Payouts\CancelPayout;
use App\Actions\Payouts\GetPayouts;
use App\Actions\Payouts\MarkPayoutPaid;
use App\Actions\Payouts\RunSettlement;
use App\Enums\SettlementKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PayPayoutRequest;
use App\Models\Event;
use App\Models\Payout;
use App\Models\SettlementRun;
use App\Models\User;
use App\Support\Money;
use App\Support\SettlementStatement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Liquidaciones (docs/ESPECIFICACION.md §3.4, tareas 1.18 y 1.42): los
 * cortes crean la liquidación de cada persona, que queda por transferir, y
 * el admin registra la transferencia ya hecha con su referencia.
 */
class PayoutController extends Controller
{
    public function index(GetPayouts $payouts): Response
    {
        Gate::authorize('viewAny', Payout::class);

        return Inertia::render('admin/finances/payouts', $payouts->handle());
    }

    /**
     * «Liquidar ahora» de todos los eventos: el mismo corte que el automático.
     */
    public function settle(Request $request, RunSettlement $settlement): RedirectResponse
    {
        Gate::authorize('settle', Payout::class);

        /** @var User $admin */
        $admin = $request->user();
        $this->toast($settlement->handle(SettlementKind::All, $admin));

        return to_route('admin.finances.index');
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

    /**
     * «Liquidar ahora» de un evento: solo lo de ese evento.
     */
    public function releaseEvent(Request $request, Event $event, RunSettlement $settlement): RedirectResponse
    {
        Gate::authorize('settle', Payout::class);

        /** @var User $admin */
        $admin = $request->user();
        $this->toast($settlement->handle(SettlementKind::Event, $admin, $event));

        return to_route('admin.sales.events.show', $event);
    }

    /**
     * El PDF del resumen que le llegó por correo a la persona (1.44). Solo
     * tienen las liquidaciones de un corte.
     */
    public function statement(Payout $payout): HttpResponse
    {
        Gate::authorize('viewAny', Payout::class);
        abort_if($payout->settlement_run_id === null, 404);

        return response(SettlementStatement::pdf($payout), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.SettlementStatement::filename($payout).'"',
        ]);
    }

    public function destroy(Payout $payout, CancelPayout $cancel): RedirectResponse
    {
        Gate::authorize('delete', $payout);

        $cancel->handle($payout);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payout cancelled.')]);

        return to_route('admin.finances.beneficiaries.show', $payout->beneficiary_id);
    }

    private function toast(SettlementRun $run): void
    {
        $message = trans_choice('{1} We settled :count payout for :amount. Transfer it from Finances.|[2,*] We settled :count payouts for :amount. Transfer them from Finances.', $run->payouts_count, [
            'count' => $run->payouts_count,
            'amount' => Money::format($run->amount),
        ]);

        if ($run->skipped_count > 0) {
            $message .= ' '.trans_choice('{1} :count person waits: not verified or without a payout account.|[2,*] :count people wait: not verified or without a payout account.', $run->skipped_count, [
                'count' => $run->skipped_count,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
