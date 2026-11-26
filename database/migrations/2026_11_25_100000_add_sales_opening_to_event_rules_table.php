<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Apertura de ventas (docs/ESPECIFICACION.md §3.1, tarea 1.33):
     * inmediata (como hasta ahora, así que los eventos que ya existen no
     * cambian), programada o manual. `sales_start_at` es la hora programada
     * o la hora en que alguien abrió las ventas. `sales_opening_reminded_at`
     * evita repetir el correo al organizador que no ha abierto las ventas
     * manuales después del cierre de la subida.
     */
    public function up(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->string('sales_opening')->default('immediate')->after('upload_deadline');
            $table->timestamp('sales_start_at')->nullable()->after('sales_opening');
            $table->timestamp('sales_opening_reminded_at')->nullable()->after('sales_start_at');
        });
    }

    public function down(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn(['sales_opening', 'sales_start_at', 'sales_opening_reminded_at']);
        });
    }
};
