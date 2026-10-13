<?php

use App\Http\Controllers\Admin\BibReviewController;
use App\Http\Controllers\Admin\OrganizerReviewController;
use App\Http\Controllers\Admin\PhotographerVerificationController;
use App\Http\Controllers\Admin\PlatformSettingsController;
use App\Http\Controllers\Admin\SportController;
use App\Http\Controllers\Admin\VerificationController;
use App\Http\Controllers\Bibs\PhotoBibController;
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

        Route::post('photographers/{photographerProfile}/verify', [PhotographerVerificationController::class, 'verify'])->name('photographers.verify');
        Route::post('photographers/{photographerProfile}/reject', [PhotographerVerificationController::class, 'reject'])->name('photographers.reject');

        Route::get('sports', [SportController::class, 'index'])->name('sports.index');
        Route::post('sports', [SportController::class, 'store'])->name('sports.store');
        Route::patch('sports/{sport}', [SportController::class, 'update'])->name('sports.update');

        Route::get('settings', [PlatformSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [PlatformSettingsController::class, 'update'])->name('settings.update');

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
    });
