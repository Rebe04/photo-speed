<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fotos ocultas por un reclamo (docs/ESPECIFICACION.md §6, «Páginas
     * legales», tarea 1.19b): quién la ocultó, cuándo y por qué. Un paquete
     * comprado antes de ocultarla la conserva (PackagePhotos).
     */
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable()->after('status');
            $table->foreignId('hidden_by')->nullable()->after('hidden_at')->constrained('users')->restrictOnDelete();
            $table->string('hidden_reason', 500)->nullable()->after('hidden_by');
        });

        // Ocultarla (HidePhoto) llena los tres; una foto visible no tiene
        // ninguno. Una oculta sin ellos cuenta como oculta desde siempre.
        DB::statement(<<<'SQL'
            ALTER TABLE photos ADD CONSTRAINT photos_hidden_check CHECK (
                (hidden_at IS NULL AND hidden_by IS NULL AND hidden_reason IS NULL)
                OR (status = 'hidden' AND hidden_at IS NOT NULL AND hidden_by IS NOT NULL AND hidden_reason IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE photos DROP CONSTRAINT photos_hidden_check');

        Schema::table('photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hidden_by');
            $table->dropColumn(['hidden_at', 'hidden_reason']);
        });
    }
};
