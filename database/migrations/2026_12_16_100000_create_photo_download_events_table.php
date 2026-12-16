<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cada descarga de una foto comprada, con la orden que la cubre: cuándo,
 * cómo (suelta, en el ZIP o entregada por el admin o el organizador) y desde
 * qué dispositivo, en categorías. Sin IP ni el User-Agent completo.
 * `photo_downloads` sigue guardando solo la primera, para el retracto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_download_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
            $table->string('source', 10);
            $table->string('device', 10)->nullable();
            $table->string('os', 10)->nullable();
            $table->string('browser', 10)->nullable();
            $table->string('app', 10)->nullable();
            $table->timestamp('created_at');

            $table->index(['order_id', 'created_at']);
            $table->index('photo_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_download_events');
    }
};
