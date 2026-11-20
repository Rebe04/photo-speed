<?php

use App\Http\Controllers\Photographer\EnrollmentController;
use App\Http\Controllers\Photographer\EventController;
use App\Http\Controllers\Photographer\EventRankingController;
use App\Http\Controllers\Photographer\PhotoController;
use App\Http\Controllers\Photographer\PhotoUploadController;
use App\Http\Controllers\Photographer\SoldPhotoController;
use Illuminate\Support\Facades\Route;

// El rol cierra la sección; qué eventos ve y si puede inscribirse lo revisan
// EventPolicy::enroll y EnrollPhotographer.
Route::middleware(['auth', 'verified', 'role:photographer'])
    ->prefix('photographer')
    ->name('photographer.')
    ->group(function () {
        Route::get('events', [EventController::class, 'index'])->name('events.index');
        Route::get('events/{event:slug}', [EventController::class, 'show'])->name('events.show');
        Route::get('events/{event:slug}/ranking', [EventRankingController::class, 'show'])->name('events.ranking');

        // Las fotos que subió a cada evento, solo para verlas (1.17b).
        Route::get('photos', [PhotoController::class, 'index'])->name('photos.index');

        // Sus fotos vendidas, sueltas o en un paquete (1.17).
        Route::get('sales/photos', [SoldPhotoController::class, 'index'])->name('sales.photos');

        Route::post('events/{event:slug}/enrollment', [EnrollmentController::class, 'store'])
            // El tercer valor es el prefijo: cada ruta con su contador.
            ->middleware('throttle:20,1,enrollment')
            ->name('events.enrollment.store');
        Route::delete('events/{event:slug}/enrollment', [EnrollmentController::class, 'destroy'])->name('events.enrollment.destroy');
        // El compartido del evento máximo, cuando el organizador lo activa o lo sube (§3.5, 1.27b).
        Route::post('events/{event:slug}/shared-discount', [EnrollmentController::class, 'acceptSharedDiscount'])
            ->middleware('throttle:20,1,shared-discount')
            ->name('events.shared-discount.store');
        // El modo del evento, si el superadmin lo cambió después de publicarlo (§3.6, 1.28).
        Route::post('events/{event:slug}/sponsored-terms', [EnrollmentController::class, 'acceptSponsoredTerms'])
            ->middleware('throttle:20,1,sponsored-terms')
            ->name('events.sponsored-terms.store');

        // Subida directa (tarea 1.7): URLs prefirmadas por lotes y una
        // confirmación por foto. Quién sube lo revisa EventPolicy::uploadPhotos.
        Route::get('events/{event:slug}/photos/upload', [PhotoUploadController::class, 'create'])->name('events.photos.create');
        Route::post('events/{event:slug}/photos/upload-urls', [PhotoUploadController::class, 'uploadUrls'])
            ->middleware('throttle:photo-upload-urls')
            ->name('events.photos.upload-urls');
        Route::post('events/{event:slug}/photos', [PhotoUploadController::class, 'store'])
            ->middleware('throttle:photo-confirm')
            ->name('events.photos.store');
    });
