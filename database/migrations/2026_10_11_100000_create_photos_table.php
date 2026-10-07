<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fotos de los eventos (docs/ESPECIFICACION.md §5 y §7). La fila nace al
     * confirmar la subida (tarea 1.7), en `uploaded`; las rutas de las
     * versiones, las medidas, el EXIF y el phash los llena el pipeline
     * desde la 1.9.
     */
    public function up(): void
    {
        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            // Sin cascada: una foto vendida no puede desaparecer con su evento ni con su fotógrafo.
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->foreignId('photographer_id')->constrained('users')->restrictOnDelete();

            // Original privado; único para que confirmar dos veces no duplique la foto.
            $table->string('original_path')->unique();
            // Nombre del archivo en la cámara: el subidor (1.8) no lo vuelve
            // a subir y la revisión de dorsales (1.11) lo muestra.
            $table->string('original_name');
            $table->unsignedBigInteger('size_bytes');

            $table->string('ocr_path')->nullable();
            $table->string('preview_path')->nullable();
            $table->string('thumb_path')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamp('taken_at')->nullable();
            $table->string('phash', 16)->nullable();

            $table->string('status', 20)->default('uploaded');
            $table->timestamps();

            $table->index(['event_id', 'status']);
            $table->index(['event_id', 'photographer_id']);
            $table->index('photographer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photos');
    }
};
