<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Personas de un evento (docs/ESPECIFICACION.md §5.1, tarea 1.11b): las
     * caras que Rekognition da por iguales. Su dorsal lo decide la 1.11c.
     */
    public function up(): void
    {
        Schema::create('face_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            // Sin ceros a la izquierda (BibNumber::normalize()), como bib_detections.
            $table->string('bib_number', 10)->nullable();
            $table->timestamps();

            $table->index(['event_id', 'bib_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('face_people');
    }
};
