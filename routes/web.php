<?php

use App\Http\Controllers\Auth\LoginLinkController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Faces\FaceDataErasureController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LocalMediaDownloadController;
use App\Http\Controllers\Orders\OrderController;
use App\Http\Controllers\Orders\OrderDownloadController;
use App\Http\Controllers\Orders\OrderHandoffController;
use App\Http\Controllers\Orders\OrderPaymentController;
use App\Http\Controllers\Orders\OrderWithdrawalController;
use App\Http\Controllers\Payments\FakeCheckoutController;
use App\Http\Controllers\Payments\PaymentWebhookController;
use App\Http\Controllers\PublicEvents\CheckoutController;
use App\Http\Controllers\PublicEvents\EventPageController;
use App\Http\Controllers\PublicEvents\SelfieSearchController;
use App\Http\Controllers\PublicLinks\LinkPageController;
use App\Http\Controllers\Purchases\PhotoArchiveController;
use App\Http\Controllers\Purchases\PurchaseController;
use App\Support\Media;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Página de enlaces y QR de los pendones (§8, 1.31): con cuenta o sin ella.
// El límite es por IP, para que nadie infle las estadísticas a mano.
Route::controller(LinkPageController::class)->middleware('throttle:120,1,link-page')->name('links.')->group(function () {
    Route::get('qr', 'qr')->name('qr');
    Route::get('enlaces', 'show')->name('show');
    Route::get('enlaces/ir/{link}', 'link')->whereNumber('link')->name('go');
    Route::get('enlaces/evento/{slug}', 'event')->name('event');
});

// Páginas públicas del evento (1.12): con cuenta o sin ella.
Route::controller(EventPageController::class)->prefix('eventos/{event:slug}')->name('events.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('resultados', 'results')->name('results');
    // «¿Cuál eres tú?» (1.36): la cara elegida queda en la sesión.
    Route::post('resultados/cara', 'chooseFace')->name('results.face.store');
    Route::delete('resultados/cara', 'forgetFace')->name('results.face.destroy');
    Route::get('sin-identificar', 'unidentified')->name('unidentified');
});

// Búsqueda por selfie (§6, 1.12b): con cuenta o sin ella.
Route::controller(SelfieSearchController::class)->prefix('eventos/{event:slug}/selfie')->name('events.selfie.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'store')->middleware('throttle:selfie-search')->name('store');
});

// Del carrito a la orden (§4.3, 1.13): con cuenta o sin ella.
Route::controller(CheckoutController::class)->prefix('eventos/{event:slug}')->name('events.')->group(function () {
    Route::post('carrito', 'store')->name('cart.store');
    Route::get('pagar', 'show')->name('checkout.show');
    // Una sesión confirma de a una: la segunda confirmación lee la sesión que guardó la primera.
    Route::post('pagar', 'confirm')->middleware('throttle:checkout')->block(10, 10)->name('checkout.confirm');
    // «¿Tienes un código?» (§3.5, 1.27), con límite de intentos.
    Route::post('pagar/codigo', 'applyCoupon')->middleware('throttle:coupon')->name('checkout.coupon.store');
    Route::delete('pagar/codigo', 'removeCoupon')->name('checkout.coupon.destroy');
    // Orden pagada fuera de la pasarela: solo el superadmin (ManualOrderRequest).
    Route::post('pagar/manual', 'manual')->middleware('auth')->block(10, 10)->name('checkout.manual');
});

// La orden: la ve su comprador o quien la creó en este navegador (1.13).
Route::get('ordenes/{order}', [OrderController::class, 'show'])->name('orders.show');
Route::post('ordenes/{order}/pagar', OrderPaymentController::class)->middleware('throttle:payment')->name('orders.pay');
Route::get('ordenes/{order}/fotos/{photo}/descargar', OrderDownloadController::class)->name('orders.download');
// Abrir la orden pagada en Chrome o Safari desde el navegador de Facebook (1.29).
Route::get('ordenes/{order}/abrir', OrderHandoffController::class)->middleware('signed')->name('orders.handoff');
// Retracto (§9, 1.19c): deshacer la orden pagada.
Route::post('ordenes/{order}/retracto', OrderWithdrawalController::class)->name('orders.withdraw');

// Entrar sin contraseña (1.16), con sesión o sin ella: el enlace puede ser
// de otra cuenta. La cuenta se busca después de revisar la firma.
Route::controller(LoginLinkController::class)->prefix('entrar-con-correo')->name('login-link.')->group(function () {
    Route::get('/', 'create')->name('create');
    Route::post('/', 'store')->middleware('throttle:login-link')->name('store');
    Route::get('{user}', 'show')->name('show');
    Route::post('{user}', 'login')->name('login');
});

// Pagos (§9, 1.14): el aviso de la pasarela, sin CSRF (bootstrap/app.php), y
// la página de la pasarela de prueba, que solo responde con la pasarela `fake`.
Route::post('webhooks/pagos', PaymentWebhookController::class)->name('payments.webhook');
Route::controller(FakeCheckoutController::class)->prefix('pagos/prueba/{reference}')->name('payments.fake.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'store')->name('store');
});

// «Borrar mis datos» (§6, 1.11d): público, con cuenta o sin ella.
Route::controller(FaceDataErasureController::class)->prefix('borrar-mis-datos')->name('face-data-erasure.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'store')->middleware('throttle:face-data-erasure')->name('store');
});

// Páginas legales (§6, 1.19): públicas, con cuenta o sin ella.
Route::controller(LegalController::class)->name('legal.')->group(function () {
    Route::get('terminos', 'terms')->name('terms');
    Route::get('privacidad', 'privacy')->name('privacy');
    Route::get('terminos/fotografos', 'photographers')->name('photographers');
    Route::get('terminos/organizadores', 'organizers')->name('organizers');
});

// El disco local de desarrollo no aplica la descarga de las URLs temporales
// como Spaces (1.16): esta ruta lo hace. En producción no existe.
if (Media::isLocal()) {
    Route::get('media-download/{path}', LocalMediaDownloadController::class)
        ->where('path', '.*')
        ->middleware('signed')
        ->name('media.download');
}

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Mis compras (§4.3, 1.16): lo que compró la cuenta y sus descargas.
    Route::controller(PurchaseController::class)->prefix('mis-compras')->name('purchases.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('fotos/{photo}/descargar', 'download')->name('download');
        // Todas las fotos del evento en un ZIP, armado en la cola (2.11).
        Route::post('{event:slug}/zip', [PhotoArchiveController::class, 'store'])->middleware('throttle:10,1')->name('archive.store');
        Route::get('zip/{archive}/descargar', [PhotoArchiveController::class, 'download'])->name('archive.download');
        Route::get('{event:slug}', 'show')->name('show');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/organizer.php';
require __DIR__.'/photographer.php';
require __DIR__.'/admin.php';
require __DIR__.'/styleguide.php';
