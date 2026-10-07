<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reglas del evento (docs/ESPECIFICACION.md §3.1). La fila existe desde
     * que el organizador las guarda por primera vez. Dinero en COP enteros,
     * comisiones en puntos básicos.
     */
    public function up(): void
    {
        Schema::create('event_rules', function (Blueprint $table) {
            $table->id();
            // Solo se borran los borradores, y con ellos sus reglas.
            $table->foreignId('event_id')->unique()->constrained()->cascadeOnDelete();

            $table->unsignedInteger('photo_price');
            $table->unsignedInteger('package_price');
            // Preventa del paquete: Fase 2 (tarea 2.6).
            $table->unsignedInteger('presale_package_price')->nullable();
            $table->timestamp('presale_ends_at')->nullable();

            // Copia de la comisión global; queda fija al publicar.
            $table->unsignedSmallInteger('platform_fee_bps');
            $table->unsignedSmallInteger('organizer_fee_bps');

            $table->unsignedInteger('max_photographers')->nullable();
            $table->unsignedInteger('max_photos_per_photographer')->nullable();
            $table->string('enrollment_mode', 20);
            $table->timestamp('upload_deadline');
            $table->timestamp('sales_end_at')->nullable();

            $table->unsignedInteger('bib_min')->nullable();
            $table->unsignedInteger('bib_max')->nullable();
            // Búsqueda facial: Fase 2 (tarea 2.2).
            $table->boolean('face_search_enabled')->default(false);
            // Null: el nombre de la plataforma.
            $table->string('watermark_text', 40)->nullable();
            // Instrucciones del organizador para los fotógrafos.
            $table->text('guidelines')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_rules');
    }
};
