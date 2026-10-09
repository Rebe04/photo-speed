<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Faces\FaceDataErasureController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// «Borrar mis datos» (§6, 1.11d): público, con cuenta o sin ella.
Route::controller(FaceDataErasureController::class)->prefix('borrar-mis-datos')->name('face-data-erasure.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'store')->middleware('throttle:face-data-erasure')->name('store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/organizer.php';
require __DIR__.'/photographer.php';
require __DIR__.'/admin.php';
require __DIR__.'/styleguide.php';
