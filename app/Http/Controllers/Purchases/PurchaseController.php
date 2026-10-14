<?php

namespace App\Http\Controllers\Purchases;

use App\Actions\Purchases\DownloadPhoto;
use App\Actions\Purchases\GetPurchasedEvent;
use App\Actions\Purchases\GetPurchases;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mis compras» (docs/ESPECIFICACION.md §4.3 y §8, tarea 1.16): los eventos
 * donde la cuenta compró, sus fotos y la descarga de cada original.
 */
class PurchaseController extends Controller
{
    public function index(Request $request, GetPurchases $purchases): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('public/purchases/index', $purchases->handle($user));
    }

    public function show(Request $request, Event $event, GetPurchasedEvent $purchase): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('public/purchases/show', $purchase->handle($user, $event));
    }

    public function download(Request $request, Photo $photo, DownloadPhoto $download): RedirectResponse
    {
        Gate::authorize('download', $photo);

        /** @var User $user */
        $user = $request->user();

        return redirect()->away($download->handle($photo, $user->id));
    }
}
