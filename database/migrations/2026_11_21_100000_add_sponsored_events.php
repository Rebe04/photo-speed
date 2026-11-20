<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El evento patrocinado (docs/ESPECIFICACION.md §3.6, tarea 1.28):
 *
 * - `events.sponsored`: el organizador paga por adelantado y los
 *   competidores descargan gratis. Se decide en borrador; después, solo el
 *   superadmin lo cambia, antes de que haya fotos y de que empiece el evento.
 * - `event_photographers.accepted_sponsored`: el modo que aceptó el
 *   fotógrafo al inscribirse o después de un cambio. Null en las
 *   inscripciones de antes: el modo normal.
 * - `sponsor_packages`: cada paquete prepagado de fotos que registra el
 *   superadmin. La suma de sus fotos es el cupo del evento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('sponsored')->default(false)->after('uses_bibs');
        });

        Schema::table('event_photographers', function (Blueprint $table) {
            $table->boolean('accepted_sponsored')->nullable()->after('shared_discount_accepted_at');
            $table->timestamp('sponsored_accepted_at')->nullable()->after('accepted_sponsored');
        });

        Schema::create('sponsor_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->index()->constrained()->restrictOnDelete();
            $table->unsignedInteger('photos');
            $table->unsignedInteger('amount');
            $table->string('method');
            $table->string('reference')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE sponsor_packages ADD CONSTRAINT sponsor_packages_photos_check CHECK (photos > 0)');
        DB::statement("ALTER TABLE sponsor_packages ADD CONSTRAINT sponsor_packages_method_check CHECK (method IN ('transfer', 'nequi', 'cash'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsor_packages');

        Schema::table('event_photographers', function (Blueprint $table) {
            $table->dropColumn(['accepted_sponsored', 'sponsored_accepted_at']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('sponsored');
        });
    }
};
