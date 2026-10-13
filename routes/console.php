<?php

use App\Models\LoginLinkUse;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Fotos que un job perdido dejó a medio pipeline (docs/ESPECIFICACION.md §5).
Schedule::command('photos:requeue-stuck')->everyTenMinutes()->withoutOverlapping()->onOneServer();

// Datos faciales de los eventos que cumplieron su plazo (docs/ESPECIFICACION.md §6).
Schedule::command('faces:delete-expired')->dailyAt('03:00')->withoutOverlapping()->onOneServer();

// Pagos cuyo aviso de la pasarela no llegó, y órdenes sin pagar (docs/ESPECIFICACION.md §9).
Schedule::command('payments:reconcile')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('orders:expire')->hourly()->withoutOverlapping()->onOneServer();

// Paquetes por repartir al cerrar la subida, y ventas que no se registraron (docs/ESPECIFICACION.md §3.3).
Schedule::command('sales:settle')->everyTenMinutes()->withoutOverlapping()->onOneServer();

// Saldos que cumplieron sus días de retención (docs/ESPECIFICACION.md §3.4, 1.18).
Schedule::command('ledger:release')->hourly()->withoutOverlapping()->onOneServer();

// Los enlaces para entrar sin contraseña ya vencidos (1.16).
Schedule::command('model:prune', ['--model' => [LoginLinkUse::class]])->daily()->onOneServer();
