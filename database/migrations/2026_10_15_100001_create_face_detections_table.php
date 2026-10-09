<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Caras de cada foto, registradas en la colección de Rekognition del
     * evento (docs/ESPECIFICACION.md §5.1, tarea 1.11b). Sin vectores ni
     * recortes: los vectores los guarda Rekognition. Se borran con la
     * colección (§6, tarea 1.11d).
     */
    public function up(): void
    {
        Schema::create('face_detections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
            // Vacía mientras una cara borrosa no se parezca a ninguna nítida.
            $table->foreignId('face_person_id')->nullable()->constrained('face_people')->nullOnDelete();
            $table->uuid('rekognition_face_id')->unique();
            // Recuadro en proporciones de la versión para OCR (0 a 1).
            $table->jsonb('bbox');
            // Nitidez de Rekognition en puntos básicos (0 a 10000).
            $table->unsignedSmallInteger('sharpness');
            // Ancho de la cara en píxeles de la versión para OCR (1920 px).
            $table->unsignedSmallInteger('width_px');
            $table->timestamps();

            $table->index('face_person_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('face_detections');
    }
};
