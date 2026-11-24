<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La página de enlaces y el QR de los pendones (docs/ESPECIFICACION.md §8,
 * tarea 1.31): los enlaces que gestiona el superadmin, sus estadísticas y
 * la configuración de la página.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('link_page_links', function (Blueprint $table) {
            $table->id();
            $table->string('title', 80);
            $table->string('url', 2048);
            $table->string('icon', 20);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'position']);
        });

        // Un escaneo de /qr, una visita directa a /enlaces o un clic en una
        // fila. Sin IP ni nada de la persona: solo qué pasó y cuándo.
        Schema::create('link_page_hits', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->foreignId('link_page_link_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            // El título del enlace o el nombre del evento al hacer clic: el
            // historial lo conserva aunque después se borre.
            $table->string('label', 200)->nullable();
            $table->timestamp('created_at');

            $table->index(['created_at', 'kind']);
        });

        Schema::table('platform_settings', function (Blueprint $table) {
            // Cuántos eventos recientes muestra la página, de 0 a 3.
            $table->unsignedTinyInteger('link_page_event_count')->default(2);
            // El texto corto bajo el logo.
            $table->string('link_page_tagline', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->dropColumn(['link_page_event_count', 'link_page_tagline']);
        });

        Schema::dropIfExists('link_page_hits');
        Schema::dropIfExists('link_page_links');
    }
};
