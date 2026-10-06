<?php

use App\Http\Controllers\StyleguideController;
use App\Http\Middleware\EnsureLocalEnvironment;
use Illuminate\Support\Facades\Route;

// Guía de estilo y pantallas de muestra con datos de ejemplo. Solo en local.
Route::middleware(EnsureLocalEnvironment::class)
    ->prefix('styleguide')
    ->name('styleguide.')
    ->controller(StyleguideController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('inicio', 'home')->name('home');
        Route::get('eventos/{slug}', 'event')->name('event');
        Route::get('eventos/{slug}/resultados', 'results')->name('results');
        Route::get('fotografo', 'photographerDashboard')->name('photographer.dashboard');
        Route::get('fotografo/subir', 'photographerUploads')->name('photographer.uploads');
    });
