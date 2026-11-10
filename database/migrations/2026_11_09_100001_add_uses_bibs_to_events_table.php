<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Si el evento usa dorsales (docs/ESPECIFICACION.md §4.1, tarea 1.23).
     * Sin dorsales no se leen con el OCR y el competidor encuentra sus fotos
     * con un selfie. Los eventos que ya existen los usan.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('uses_bibs')->default(true)->after('has_minors');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('uses_bibs');
        });
    }
};
