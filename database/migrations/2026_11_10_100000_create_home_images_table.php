<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fotos del inicio que el admin maneja desde el gestor de contenidos (1.24):
 * el hero, «Así de rápido» e «Instantes».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_images', function (Blueprint $table) {
            $table->id();
            $table->string('section', 16);
            // Orden dentro de «Instantes»; en el hero y «Así de rápido», 0.
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 16);
            // El original subido, privado: con él se vuelve a recortar.
            $table->string('original_path');
            $table->unsignedInteger('original_width')->nullable();
            $table->unsignedInteger('original_height')->nullable();
            // Recorte en fracciones del original: [izquierda, arriba, ancho, alto].
            $table->json('crop')->nullable();
            // Cambia con cada subida o recorte: un job viejo no pisa uno nuevo.
            $table->string('processing_token', 32)->nullable();
            // Base de las versiones WebP públicas ({path}-{ancho}.webp), ya recortadas.
            $table->string('path')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt', 200)->nullable();
            $table->string('credit_author', 80)->nullable();
            $table->string('sport', 40)->nullable();
            $table->string('caption', 120)->nullable();
            $table->string('exposure', 80)->nullable();
            $table->string('bib', 10)->nullable();
            // Recuadro del dorsal en fracciones de la foto recortada.
            $table->json('bib_box')->nullable();
            $table->timestamps();

            $table->index(['section', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_images');
    }
};
