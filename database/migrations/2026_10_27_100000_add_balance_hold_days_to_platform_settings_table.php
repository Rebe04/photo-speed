<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Días de retención: cuánto espera la parte de cada venta antes de
     * poderse liquidar, para cubrir devoluciones y contracargos
     * (docs/ESPECIFICACION.md §3.4, tarea 1.18). Antes era
     * config('photospeed.balance_hold_days'); ahora lo cambia el admin.
     */
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('balance_hold_days')->default(8)->after('min_package_fee');
        });
    }

    public function down(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->dropColumn('balance_hold_days');
        });
    }
};
