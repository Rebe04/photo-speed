<?php

use App\Http\Controllers\Admin\BibReviewController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\HiddenPhotoController;
use App\Http\Controllers\Admin\HomeContentController;
use App\Http\Controllers\Admin\LinkPageController;
use App\Http\Controllers\Admin\OrderPhotoController;
use App\Http\Controllers\Admin\OrderSupportController;
use App\Http\Controllers\Admin\OrganizerReviewController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\PhotographerVerificationController;
use App\Http\Controllers\Admin\PhotoUploadController;
use App\Http\Controllers\Admin\PlatformSettingsController;
use App\Http\Controllers\Admin\RefundController;
use App\Http\Controllers\Admin\SalesController;
use App\Http\Controllers\Admin\SettlementController;
use App\Http\Controllers\Admin\SponsorshipController;
use App\Http\Controllers\Admin\SportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VerificationController;
use App\Http\Controllers\Bibs\PersonBibController;
use App\Http\Controllers\Bibs\PersonFacesController;
use App\Http\Controllers\Bibs\PersonSplitController;
use App\Http\Controllers\Bibs\PhotoBibController;
use App\Http\Controllers\EventSalesOpeningController;
use Illuminate\Support\Facades\Route;

// La autorización fina va en las Policies; el middleware de rol cierra la
// sección entera.
Route::middleware(['auth', 'verified', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('verifications', VerificationController::class)->name('verifications.index');

        // Usuarios: lista, ficha y soporte (1.25). Las acciones que envían correos llevan límite.
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
        // El tercer valor es el prefijo: cada ruta con su contador.
        Route::middleware('throttle:20,1,admin-user-support')->group(function () {
            Route::post('users/{user}/password-reset', [UserController::class, 'sendPasswordReset'])->name('users.password-reset');
            Route::post('users/{user}/verification', [UserController::class, 'resendVerification'])->name('users.verification');
            Route::post('users/{user}/disable', [UserController::class, 'disable'])->name('users.disable');
            Route::post('users/{user}/enable', [UserController::class, 'enable'])->name('users.enable');
        });
        Route::delete('users/{user}/two-factor', [UserController::class, 'resetTwoFactor'])->name('users.two-factor.destroy');

        Route::post('organizers/{organizerProfile}/approve', [OrganizerReviewController::class, 'approve'])->name('organizers.approve');
        Route::post('organizers/{organizerProfile}/reject', [OrganizerReviewController::class, 'reject'])->name('organizers.reject');

        Route::post('photographers/{photographerProfile}/verify', [PhotographerVerificationController::class, 'verify'])->name('photographers.verify');
        Route::post('photographers/{photographerProfile}/reject', [PhotographerVerificationController::class, 'reject'])->name('photographers.reject');

        Route::get('sports', [SportController::class, 'index'])->name('sports.index');
        Route::post('sports', [SportController::class, 'store'])->name('sports.store');
        Route::patch('sports/{sport}', [SportController::class, 'update'])->name('sports.update');

        // Libro contable, saldos y liquidaciones (1.18 y 1.42).
        Route::get('finances', [FinanceController::class, 'index'])->name('finances.index');
        Route::get('finances/beneficiaries/{user}', [FinanceController::class, 'show'])->name('finances.beneficiaries.show');
        // Historial de cortes (1.43).
        Route::get('finances/settlements', [SettlementController::class, 'index'])->name('finances.settlements.index');
        Route::get('finances/settlements/{settlementRun}', [SettlementController::class, 'show'])->name('finances.settlements.show');
        Route::get('payouts', [PayoutController::class, 'index'])->name('payouts.index');
        // «Liquidar ahora» de todos los eventos, solo el superadmin (RunSettlement).
        Route::post('payouts/settle', [PayoutController::class, 'settle'])->name('payouts.settle');
        Route::post('payouts/{payout}/pay', [PayoutController::class, 'pay'])->name('payouts.pay');
        Route::get('payouts/{payout}/statement', [PayoutController::class, 'statement'])->name('payouts.statement');
        Route::delete('payouts/{payout}', [PayoutController::class, 'destroy'])->name('payouts.destroy');

        // Ventas por evento y devoluciones de pagos sobrantes (1.18b).
        Route::get('sales', [SalesController::class, 'index'])->name('sales.index');
        Route::get('sales/events/{event}', [SalesController::class, 'event'])->name('sales.events.show');
        // «Liquidar ahora» de un evento, solo el superadmin (RunSettlement).
        Route::post('sales/events/{event}/release', [PayoutController::class, 'releaseEvent'])->name('sales.events.release');
        // «Abrir ventas» (1.33), la misma acción del organizador.
        Route::post('sales/events/{event}/open', EventSalesOpeningController::class)->name('sales.events.open');
        Route::get('orders/{order}', [SalesController::class, 'order'])->name('orders.show');
        // Entregar las fotos de la orden por otro medio, como WhatsApp (1.30).
        Route::get('orders/{order}/photos/{photo}/download', OrderPhotoController::class)->name('orders.photos.download');
        // Soporte de la orden (1.26): reenviar el correo de compra y corregir el correo del comprador,
        // o pasar la compra a la cuenta que ya tiene el correo correcto (1.45).
        Route::middleware('throttle:20,1,admin-order-support')->group(function () {
            Route::post('orders/{order}/purchase-email', [OrderSupportController::class, 'resendPurchase'])->name('orders.purchase-email');
            Route::post('orders/{order}/buyer-email', [OrderSupportController::class, 'changeBuyerEmail'])->name('orders.buyer-email');
            Route::post('orders/{order}/move-to-account', [OrderSupportController::class, 'moveToAccount'])->name('orders.move-to-account');
        });
        // Cupones de descuento, solo el superadmin (1.27, CouponPolicy).
        // El evento patrocinado (§3.6, 1.28): solo el superadmin (EventPolicy::sponsor).
        Route::get('sponsored', [SponsorshipController::class, 'index'])->name('sponsored.index');
        Route::middleware('throttle:30,1,admin-sponsored')->group(function () {
            Route::put('sponsored/events/{event}', [SponsorshipController::class, 'update'])->name('sponsored.events.update');
            Route::post('sponsored/events/{event}/packages', [SponsorshipController::class, 'storePackage'])->name('sponsored.packages.store');
            // El comprobante de una transferencia del organizador (1.28b).
            Route::post('sponsored/packages/{package}/approve', [SponsorshipController::class, 'approve'])->name('sponsored.packages.approve');
            Route::post('sponsored/packages/{package}/reject', [SponsorshipController::class, 'reject'])->name('sponsored.packages.reject');
        });

        Route::get('coupons', [CouponController::class, 'index'])->name('coupons.index');
        Route::post('coupons', [CouponController::class, 'store'])->name('coupons.store');
        Route::patch('coupons/{coupon}', [CouponController::class, 'update'])->name('coupons.update');
        Route::post('coupons/{coupon}/send', [CouponController::class, 'send'])
            ->middleware('throttle:20,1,admin-coupon-send')
            ->name('coupons.send');

        Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
        Route::post('payments/{payment}/refund', [RefundController::class, 'store'])->name('payments.refund');

        // Eventos publicados y cancelar uno que el organizador canceló (1.41),
        // solo el superadmin (EventPolicy::cancel): sin fotos ni órdenes se
        // borra; con ellas queda oculto y sin ventas.
        Route::get('events', [EventController::class, 'index'])->name('events.index');
        Route::delete('events/{event}', [EventController::class, 'destroy'])
            ->middleware('throttle:10,1,admin-event-cancel')
            ->name('events.destroy');

        // Subir fotos a nombre de un fotógrafo del evento (1.38), solo el
        // superadmin (EventPolicy::uploadPhotosFor). La misma subida directa
        // del fotógrafo, con sus mismos límites.
        Route::get('events/{event}/photos/upload', [PhotoUploadController::class, 'create'])->name('events.photos.create');
        Route::post('events/{event}/photographers/{photographer}/photos/upload-urls', [PhotoUploadController::class, 'uploadUrls'])
            ->middleware('throttle:photo-upload-urls')
            ->name('events.photos.upload-urls');
        Route::post('events/{event}/photographers/{photographer}/photos', [PhotoUploadController::class, 'store'])
            ->middleware('throttle:photo-confirm')
            ->name('events.photos.store');

        // Fotos ocultas por un reclamo (1.19b).
        Route::get('photos/hidden', [HiddenPhotoController::class, 'index'])->name('photos.hidden.index');
        Route::post('photos/{photo}/hide', [HiddenPhotoController::class, 'store'])->name('photos.hide');
        Route::delete('photos/{photo}/hide', [HiddenPhotoController::class, 'destroy'])->name('photos.unhide');

        Route::get('settings', [PlatformSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [PlatformSettingsController::class, 'update'])->name('settings.update');
        // Los precios de los paquetes del evento patrocinado (§3.6, 1.28b).
        Route::put('settings/sponsored', [PlatformSettingsController::class, 'updateSponsored'])->name('settings.sponsored.update');

        // La página de enlaces y el QR de los pendones, solo el superadmin (1.31, LinkPageLinkPolicy).
        Route::get('links', [LinkPageController::class, 'index'])->name('links.index');
        Route::put('links/settings', [LinkPageController::class, 'updateSettings'])->name('links.settings.update');
        Route::post('links', [LinkPageController::class, 'store'])->name('links.store');
        Route::put('links/{linkPageLink}', [LinkPageController::class, 'update'])->name('links.update');
        Route::post('links/{linkPageLink}/move', [LinkPageController::class, 'move'])->name('links.move');
        Route::delete('links/{linkPageLink}', [LinkPageController::class, 'destroy'])->name('links.destroy');

        // Gestor de contenidos del inicio (1.24).
        Route::get('home-content', [HomeContentController::class, 'edit'])->name('home-content.edit');
        Route::post('home-content/upload-url', [HomeContentController::class, 'uploadUrl'])
            ->middleware('throttle:30,1,home-content-upload')
            ->name('home-content.upload-url');
        Route::post('home-content/images', [HomeContentController::class, 'store'])->name('home-content.images.store');
        Route::patch('home-content/images/{homeImage}', [HomeContentController::class, 'update'])->name('home-content.images.update');
        Route::put('home-content/images/{homeImage}/crop', [HomeContentController::class, 'crop'])->name('home-content.images.crop');
        Route::post('home-content/images/{homeImage}/move', [HomeContentController::class, 'move'])->name('home-content.images.move');
        Route::delete('home-content/images/{homeImage}', [HomeContentController::class, 'destroy'])->name('home-content.images.destroy');

        // Identificación de dorsales (1.11), en cualquier evento. Las mismas acciones están en routes/organizer.php.
        Route::get('bibs', [BibReviewController::class, 'index'])->name('bibs.index');
        Route::get('events/{event}/bibs', [BibReviewController::class, 'show'])->name('events.bibs.index');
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
