<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dorsales de cada foto (docs/ESPECIFICACION.md §5 y §7). Los lee
     * DetectBibsJob (tarea 1.10) y el organizador o el admin los corrigen o agregan (1.11).
     */
    public function up(): void
    {
        Schema::create('bib_detections', function (Blueprint $table) {
            $table->id();
            // Salen de la foto: no tienen sentido sin ella.
            $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
            // Sin ceros a la izquierda (BibNumber::normalize()).
            $table->string('bib_number', 10);
            // Confianza de la lectura en puntos básicos (9734 = 97,34 %); vacía si es manual.
            $table->unsignedSmallInteger('confidence')->nullable();
            // Recuadro en proporciones de la imagen (0 a 1): sirve para cualquier tamaño.
            $table->jsonb('bbox')->nullable();
            $table->string('source', 10);
            $table->string('status', 10);
            $table->timestamps();

            // Un dorsal una sola vez por foto.
            $table->unique(['photo_id', 'bib_number']);
            // Búsqueda por dorsal (1.12).
            $table->index(['bib_number', 'photo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bib_detections');
    }
};
