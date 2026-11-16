<?php

use App\Http\Controllers\Settings\OrganizerProfileController;
use App\Http\Controllers\Settings\PayoutAccountController;
use App\Http\Controllers\Settings\PhotographerApplicationController;
use App\Http\Controllers\Settings\PhotographerProfileController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Middleware\RequirePasswordWhenSet;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Sin contraseña (cuentas del checkout, 1.16) entra directo, a crearla.
    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePasswordWhenSet::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        // El tercer valor es el prefijo: cada ruta con su contador.
        ->middleware('throttle:6,1,password-update')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    Route::get('settings/photographer', [PhotographerProfileController::class, 'edit'])->name('photographer-profile.edit');
    Route::patch('settings/photographer', [PhotographerProfileController::class, 'update'])->name('photographer-profile.update');
    // Pedir el rol de fotógrafo y enviar la postulación a revisión (1.3b).
    Route::post('settings/photographer/role', [PhotographerApplicationController::class, 'become'])
        ->middleware('throttle:6,1,photographer-become')
        ->name('photographer-profile.become');
    Route::post('settings/photographer/application', [PhotographerApplicationController::class, 'submit'])
        ->middleware('throttle:6,1,photographer-submit')
        ->name('photographer-profile.submit');

    Route::get('settings/organizer', [OrganizerProfileController::class, 'edit'])->name('organizer-profile.edit');
    Route::patch('settings/organizer', [OrganizerProfileController::class, 'update'])->name('organizer-profile.update');

    // Ver o cambiar dónde se cobra pide confirmar la contraseña.
    Route::middleware(RequirePassword::class)->group(function () {
        Route::get('settings/payout', [PayoutAccountController::class, 'edit'])->name('payout-account.edit');
        Route::put('settings/payout', [PayoutAccountController::class, 'update'])
            ->middleware('throttle:6,1,payout-account-update')
            ->name('payout-account.update');
    });
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
