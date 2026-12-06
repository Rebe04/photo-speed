<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Payouts\GetBeneficiaryLedger;
use App\Actions\Payouts\GetFinances;
use App\Actions\Payouts\PreviewSettlement;
use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Finanzas del admin (docs/ESPECIFICACION.md §3.4 y §8, tarea 1.18): el
 * libro contable, los saldos de fotógrafos y organizadores y el libro de
 * cada uno.
 */
class FinanceController extends Controller
{
    public function index(Request $request, GetFinances $finances, PreviewSettlement $preview): Response
    {
        Gate::authorize('viewAny', Payout::class);

        // «Liquidar ahora» de todos los eventos, solo el superadmin (1.42).
        $canSettle = $request->user()?->can('settle', Payout::class) ?? false;

        return Inertia::render('admin/finances/index', [
            ...$finances->handle(),
            'canSettle' => $canSettle,
            // Su vista previa, solo al abrir el diálogo (1.43).
            ...($canSettle ? ['settlementPreview' => Inertia::optional(fn (): array => $preview->handle())] : []),
        ]);
    }

    public function show(Request $request, User $user, GetBeneficiaryLedger $ledger): Response
    {
        Gate::authorize('viewAny', Payout::class);

        return Inertia::render('admin/finances/beneficiary', [
            ...$ledger->handle($user),
            // Su propia liquidación la maneja otro admin (PayoutPolicy).
            'canManage' => $request->user()?->can('manage', [Payout::class, $user]) ?? false,
        ]);
    }
}
