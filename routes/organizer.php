<?php

use App\Http\Controllers\Bibs\PersonBibController;
use App\Http\Controllers\Bibs\PersonFacesController;
use App\Http\Controllers\Bibs\PersonSplitController;
use App\Http\Controllers\Bibs\PhotoBibController;
use App\Http\Controllers\EventSalesOpeningController;
use App\Http\Controllers\Organizer\EventBibController;
use App\Http\Controllers\Organizer\EventController;
use App\Http\Controllers\Organizer\EventCouponController;
use App\Http\Controllers\Organizer\EventCoverController;
use App\Http\Controllers\Organizer\EventOrderController;
use App\Http\Controllers\Organizer\EventPhotographerController;
use App\Http\Controllers\Organizer\EventRulesController;
use App\Http\Controllers\Organizer\EventSalesController;
use App\Http\Controllers\Organizer\EventSponsorshipController;
use Illuminate\Support\Facades\Route;

// El rol cierra la sección; que cada evento sea del organizador lo revisa EventPolicy.
Route::middleware(['auth', 'verified', 'role:organizer'])
    ->prefix('organizer')
    ->name('organizer.')
    ->group(function () {
        Route::resource('events', EventController::class)->except('show');
        Route::post('events/{event}/publish', [EventController::class, 'publish'])->name('events.publish');

        Route::post('events/{event}/cover/upload-url', [EventCoverController::class, 'uploadUrl'])
            // El tercer valor es el prefijo: cada ruta con su contador.
            ->middleware('throttle:20,1,event-cover-upload')
            ->name('events.cover.upload-url');
        Route::post('events/{event}/cover', [EventCoverController::class, 'store'])->name('events.cover.store');

        Route::get('events/{event}/rules', [EventRulesController::class, 'edit'])->name('events.rules.edit');
        Route::put('events/{event}/rules', [EventRulesController::class, 'update'])->name('events.rules.update');

        Route::get('events/{event}/photographers', [EventPhotographerController::class, 'index'])->name('events.photographers.index');
        Route::post('events/{event}/photographers/invite', [EventPhotographerController::class, 'invite'])
            ->middleware('throttle:20,1,photographer-invite')
            ->name('events.photographers.invite');
        Route::post('events/{event}/photographers/{enrollment}/approve', [EventPhotographerController::class, 'approve'])
            ->scopeBindings()
            ->name('events.photographers.approve');
        Route::post('events/{event}/photographers/{enrollment}/reject', [EventPhotographerController::class, 'reject'])
            ->scopeBindings()
            ->name('events.photographers.reject');

        Route::get('events/{event}/sales', [EventSalesController::class, 'index'])->name('events.sales.index');
        // «Abrir ventas» (1.33): apertura manual, o antes de la hora en la programada.
        Route::post('events/{event}/sales/open', EventSalesOpeningController::class)->name('events.sales.open');

        // Entregar las fotos de una orden (1.30): se abre con su número y el
        // correo del comprador, con límite de intentos.
        Route::post('events/{event}/orders', [EventOrderController::class, 'lookup'])
            ->middleware('throttle:10,1,organizer-order-lookup')
            ->name('events.orders.lookup');
        Route::get('events/{event}/orders/{order}', [EventOrderController::class, 'show'])->name('events.orders.show');
        Route::get('events/{event}/orders/{order}/photos/{photo}/download', [EventOrderController::class, 'download'])
            ->name('events.orders.photos.download');

        // Sus cupones (§3.5, 1.27b).
        // El patrocinio (§3.6, 1.28b): los paquetes de fotos del evento patrocinado.
        Route::get('events/{event}/sponsorship', [EventSponsorshipController::class, 'index'])->name('events.sponsorship.index');
        Route::middleware('throttle:20,1,organizer-sponsorship')->group(function () {
            Route::post('events/{event}/sponsorship', [EventSponsorshipController::class, 'store'])->name('events.sponsorship.store');
            Route::post('events/{event}/sponsorship/receipt-url', [EventSponsorshipController::class, 'receiptUrl'])->name('events.sponsorship.receipt-url');
            Route::post('events/{event}/sponsorship/packages/{package}/pay', [EventSponsorshipController::class, 'pay'])->name('events.sponsorship.packages.pay');
        });

        Route::get('events/{event}/coupons', [EventCouponController::class, 'index'])->name('events.coupons.index');
        Route::post('events/{event}/coupons', [EventCouponController::class, 'store'])
            ->middleware('throttle:30,1,organizer-coupon-store')
            ->name('events.coupons.store');
        Route::patch('events/{event}/coupons/{coupon}', [EventCouponController::class, 'update'])->name('events.coupons.update');

        // Identificación de dorsales (1.11). Las mismas acciones están en routes/admin.php.
        Route::get('events/{event}/bibs', [EventBibController::class, 'index'])->name('events.bibs.index');
        Route::prefix('events/{event}/bibs/photos/{photo}')
            ->name('events.bibs.')
            ->scopeBindings()
            ->group(function () {
                Route::post('detections', [PhotoBibController::class, 'store'])->name('store');
                Route::post('detections/{bibDetection}/confirm', [PhotoBibController::class, 'confirm'])->name('confirm');
                Route::post('detections/{bibDetection}/reject', [PhotoBibController::class, 'reject'])->name('reject');
                Route::post('without-bib', [PhotoBibController::class, 'markWithoutBib'])->name('without-bib.store');
                Route::delete('without-bib', [PhotoBibController::class, 'reopen'])->name('without-bib.destroy');
            });
        // El dorsal asignado a mano a una persona (1.35).
        Route::post('events/{event}/bibs/people/{facePerson}', [PersonBibController::class, 'store'])->scopeBindings()->name('events.bibs.people.store');
        Route::delete('events/{event}/bibs/people/{facePerson}', [PersonBibController::class, 'destroy'])->scopeBindings()->name('events.bibs.people.destroy');
        // Personas del dorsal, caras de una persona y separarlas (1.37).
        Route::get('events/{event}/bibs/people', [PersonFacesController::class, 'index'])->name('events.bibs.people.index');
        Route::get('events/{event}/bibs/people/{facePerson}', [PersonFacesController::class, 'show'])->scopeBindings()->name('events.bibs.people.show');
        Route::post('events/{event}/bibs/people/{facePerson}/split', [PersonSplitController::class, 'store'])->scopeBindings()->name('events.bibs.people.split.store');
        Route::delete('events/{event}/bibs/people/{facePerson}/split', [PersonSplitController::class, 'destroy'])->scopeBindings()->name('events.bibs.people.split.destroy');
        Route::post('events/{event}/bibs/people-merge', [PersonSplitController::class, 'merge'])->name('events.bibs.people.merge');
    });
