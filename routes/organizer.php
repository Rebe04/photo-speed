<?php

use App\Http\Controllers\Organizer\EventController;
use App\Http\Controllers\Organizer\EventCoverController;
use Illuminate\Support\Facades\Route;

// El rol cierra la sección; que cada evento sea del organizador lo revisa EventPolicy.
Route::middleware(['auth', 'verified', 'role:organizer'])
    ->prefix('organizer')
    ->name('organizer.')
    ->group(function () {
        Route::resource('events', EventController::class)->except('show');
        Route::post('events/{event}/publish', [EventController::class, 'publish'])->name('events.publish');

        Route::post('events/{event}/cover/upload-url', [EventCoverController::class, 'uploadUrl'])
            ->middleware('throttle:20,1')
            ->name('events.cover.upload-url');
        Route::post('events/{event}/cover', [EventCoverController::class, 'store'])->name('events.cover.store');
    });
