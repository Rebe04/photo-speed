<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Datos de exposición de la foto, leídos por ProcessPhotoJob (tarea 1.9):
     * la línea del visor los muestra (docs/BRAND.md §8) y el descarte de
     * duplicados compara las fracciones de segundo de la toma.
     */
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->jsonb('exif')->nullable()->after('taken_at');
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('exif');
        });
    }
};
