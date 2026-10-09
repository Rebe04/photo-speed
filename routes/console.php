<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Fotos que un job perdido dejó a medio pipeline (docs/ESPECIFICACION.md §5).
Schedule::command('photos:requeue-stuck')->everyTenMinutes()->withoutOverlapping()->onOneServer();
