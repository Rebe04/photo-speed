<?php

use App\Http\Controllers\Photographer\EnrollmentController;
use App\Http\Controllers\Photographer\EventController;
use Illuminate\Support\Facades\Route;

// El rol cierra la sección; qué eventos ve y si puede inscribirse lo revisan
// EventPolicy::enroll y EnrollPhotographer.
Route::middleware(['auth', 'verified', 'role:photographer'])
    ->prefix('photographer')
    ->name('photographer.')
    ->group(function () {
        Route::get('events', [EventController::class, 'index'])->name('events.index');
        Route::get('events/{event:slug}', [EventController::class, 'show'])->name('events.show');

        Route::post('events/{event:slug}/enrollment', [EnrollmentController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('events.enrollment.store');
        Route::delete('events/{event:slug}/enrollment', [EnrollmentController::class, 'destroy'])->name('events.enrollment.destroy');
    });
