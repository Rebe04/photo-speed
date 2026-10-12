<?php

use App\Http\Controllers\StyleguideController;
use App\Http\Middleware\EnsureLocalEnvironment;
use Illuminate\Support\Facades\Route;

// Guía de estilo con datos de ejemplo. Solo en local.
Route::middleware(EnsureLocalEnvironment::class)
    ->prefix('styleguide')
    ->name('styleguide.')
    ->controller(StyleguideController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
    });
