<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El ZIP con todas las fotos que una cuenta compró en un evento
 * (docs/ESPECIFICACION.md §4.3, tarea 2.11): se arma en la cola y vive en
 * Spaces unas horas (`archive_hours`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_archives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10);
            // Las fotos que lleva, ordenadas: si cambian (llegan fotos al
            // paquete, se deshace una orden), el ZIP ya no sirve.
            $table->jsonb('photo_ids');
            $table->char('photo_ids_hash', 64);
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'event_id', 'photo_ids_hash']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_archives');
    }
};
