<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inscripciones de fotógrafos a eventos (docs/ESPECIFICACION.md §4.2).
     * Una por fotógrafo y evento: quien fue rechazado o retirado por el
     * organizador no vuelve a pedir cupo; el organizador puede aprobarlo.
     */
    public function up(): void
    {
        Schema::create('event_photographers', function (Blueprint $table) {
            $table->id();
            // Solo se borran los borradores, y un borrador no tiene inscritos.
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            // Lo mantiene la subida de fotos (tarea 1.7).
            $table->unsignedInteger('photos_count')->default(0);
            // Cuándo aceptó las instrucciones del evento; null si no había.
            $table->timestamp('guidelines_accepted_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'user_id']);
            $table->index(['event_id', 'status']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_photographers');
    }
};
