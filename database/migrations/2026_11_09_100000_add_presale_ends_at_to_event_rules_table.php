<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hora de cierre de la preventa (docs/ESPECIFICACION.md §3.1, tarea
     * 1.21): opcional, entre el inicio del evento y el cierre de la subida.
     * Vacía, la preventa cierra con la subida, como desde la 1.15c.
     */
    public function up(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->timestamp('presale_ends_at')->nullable()->after('presale_package_price');
        });
    }

    public function down(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn('presale_ends_at');
        });
    }
};
