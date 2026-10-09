<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * «Borrar mis datos» (docs/ESPECIFICACION.md §6, tarea 1.11d): el
     * titular borra sus caras con un selfie. Sus dorsales y el de su persona
     * se conservan, y la identificación por cara (1.11c) ya no toca lo que
     * decidió con esas caras. El selfie deja su registro en `face_consents`,
     * como el de la búsqueda (1.12b).
     */
    public function up(): void
    {
        Schema::table('face_people', function (Blueprint $table) {
            $table->timestamp('faces_erased_at')->nullable()->after('bib_number');
        });

        Schema::table('bib_detections', function (Blueprint $table) {
            $table->timestamp('face_erased_at')->nullable()->after('reviewed_at');
        });

        Schema::create('face_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            // Vacío en el borrado: busca en todos los eventos.
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 20);
            $table->string('consent_version', 40);
            $table->string('ip', 45);
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('consented_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('event_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('face_consents');

        Schema::table('bib_detections', function (Blueprint $table) {
            $table->dropColumn('face_erased_at');
        });

        Schema::table('face_people', function (Blueprint $table) {
            $table->dropColumn('faces_erased_at');
        });
    }
};
