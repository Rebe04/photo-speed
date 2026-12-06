<?php

use App\Models\LoginLinkUse;
use App\Models\PhotoArchive;
use App\Support\SettlementSchedule;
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

// Respaldo de la base en Spaces, los viejos que sobran y el aviso si el último
// tiene más de un día (config/backup.php, 1.20). Solo en producción.
Schedule::command('backup:clean')->dailyAt('01:30')->environments('production')->withoutOverlapping()->onOneServer();
Schedule::command('backup:run', ['--only-db'])->dailyAt('02:00')->environments('production')->withoutOverlapping()->onOneServer();
Schedule::command('backup:monitor')->dailyAt('08:00')->environments('production')->onOneServer();

// Originales y portadas que se subieron y nunca se confirmaron (docs/ESPECIFICACION.md §5, 1.20).
Schedule::command('uploads:prune')->dailyAt('04:30')->withoutOverlapping()->onOneServer();

// Pagos cuyo aviso de la pasarela no llegó, y órdenes sin pagar (docs/ESPECIFICACION.md §9).
Schedule::command('payments:reconcile')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('orders:expire')->hourly()->withoutOverlapping()->onOneServer();

// Paquetes por repartir al cerrar la subida, y ventas que no se registraron (docs/ESPECIFICACION.md §3.3).
Schedule::command('sales:settle')->everyTenMinutes()->withoutOverlapping()->onOneServer();

// Ventas manuales sin abrir después del cierre de la subida: aviso al organizador (§3.1, 1.33).
Schedule::command('sales:remind-opening')->hourly()->withoutOverlapping()->onOneServer();

// El estado de los saldos de los eventos que cerraron la subida (docs/ESPECIFICACION.md §3.4, 1.18 y 1.42).
Schedule::command('ledger:release')->hourly()->withoutOverlapping()->onOneServer();

// Los cortes de liquidación: el 15 y el último día del mes, en hora de Colombia (§3.4, 1.42).
Schedule::command('payouts:settle')->monthlyOn(SettlementSchedule::MID_MONTH_DAY, SettlementSchedule::TIME)->withoutOverlapping()->onOneServer();
Schedule::command('payouts:settle')->lastDayOfMonth(SettlementSchedule::TIME)->withoutOverlapping()->onOneServer();

// Los enlaces para entrar sin contraseña ya vencidos (1.16).
Schedule::command('model:prune', ['--model' => [LoginLinkUse::class]])->daily()->onOneServer();

// Los ZIP de fotos compradas que vencieron, de la tabla y de Spaces (2.11).
Schedule::command('model:prune', ['--model' => [PhotoArchive::class]])->hourly()->withoutOverlapping()->onOneServer();
