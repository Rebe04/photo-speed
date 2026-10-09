<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Todos los eventos usan el reconocimiento facial, sin opción de apagarlo
     * (docs/ESPECIFICACION.md §12, decisión 18).
     */
    public function up(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn('face_search_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->boolean('face_search_enabled')->default(false)->after('bib_max');
        });
    }
};
