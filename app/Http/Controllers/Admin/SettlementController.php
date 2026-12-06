<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Payouts\GetSettlementRun;
use App\Actions\Payouts\GetSettlementRuns;
use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Models\SettlementRun;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Historial de cortes de liquidación (docs/ESPECIFICACION.md §3.4, tarea
 * 1.43): cada corte con su resumen por persona y por evento. Lo ve
 * cualquier admin, como el resto de Finanzas.
 */
class SettlementController extends Controller
{
    public function index(GetSettlementRuns $runs): Response
    {
        Gate::authorize('viewAny', Payout::class);

        return Inertia::render('admin/finances/settlements', $runs->handle());
    }

    public function show(SettlementRun $settlementRun, GetSettlementRun $run): Response
    {
        Gate::authorize('viewAny', Payout::class);

        return Inertia::render('admin/finances/settlement', $run->handle($settlementRun));
    }
}
