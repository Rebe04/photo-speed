<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dorsales con ceros a la izquierda (docs/ESPECIFICACION.md §3.1 y §5,
     * tarea 1.34): el «6» de la pantaloneta no es el dorsal 006.
     */
    public function up(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            // Cifras de cada dorsal, si el primero se escribió con ceros
            // («0001» son 4). Vacío: sin ceros a la izquierda.
            $table->unsignedTinyInteger('bib_digits')->nullable()->after('bib_max');
        });

        Schema::table('bib_detections', function (Blueprint $table) {
            // Lo que leyó el OCR, con sus ceros («006»). Vacío en los
            // dorsales a mano, en los que puso la cara y en las lecturas
            // de antes de la 1.34.
            $table->string('detected_text', 30)->nullable()->after('bib_number');
        });
    }

    public function down(): void
    {
        Schema::table('bib_detections', function (Blueprint $table) {
            $table->dropColumn('detected_text');
        });

        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn('bib_digits');
        });
    }
};
