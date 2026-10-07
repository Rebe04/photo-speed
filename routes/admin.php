<?php

use App\Http\Controllers\Admin\OrganizerReviewController;
use App\Http\Controllers\Admin\PhotographerVerificationController;
use App\Http\Controllers\Admin\PlatformSettingsController;
use App\Http\Controllers\Admin\SportController;
use App\Http\Controllers\Admin\VerificationController;
use Illuminate\Support\Facades\Route;

// La autorización fina va en las Policies; el middleware de rol cierra la
// sección entera.
Route::middleware(['auth', 'verified', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('verifications', VerificationController::class)->name('verifications.index');

        Route::post('organizers/{organizerProfile}/approve', [OrganizerReviewController::class, 'approve'])->name('organizers.approve');
        Route::post('organizers/{organizerProfile}/reject', [OrganizerReviewController::class, 'reject'])->name('organizers.reject');

        Route::post('photographers/{photographerProfile}/verify', PhotographerVerificationController::class)->name('photographers.verify');

        Route::get('sports', [SportController::class, 'index'])->name('sports.index');
        Route::post('sports', [SportController::class, 'store'])->name('sports.store');
        Route::patch('sports/{sport}', [SportController::class, 'update'])->name('sports.update');

        Route::get('settings', [PlatformSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [PlatformSettingsController::class, 'update'])->name('settings.update');
    });
