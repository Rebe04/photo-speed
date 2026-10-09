<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Caras del evento (docs/ESPECIFICACION.md §5.1, tarea 1.11b): qué fotos
     * ya pasaron por IndexFacesJob y a qué cara pertenece cada dorsal leído.
     */
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            // La foto ya está en `ready` antes de registrar sus caras: esta
            // marca le dice a photos:requeue-stuck cuáles faltan.
            $table->timestamp('faces_indexed_at')->nullable()->after('bibs_reviewed_by');
        });

        Schema::table('bib_detections', function (Blueprint $table) {
            // La cara que tiene encima el dorsal. Se vacía al borrar los datos faciales (1.11d).
            $table->foreignId('face_detection_id')->nullable()->after('photo_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bib_detections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('face_detection_id');
        });

        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('faces_indexed_at');
        });
    }
};
