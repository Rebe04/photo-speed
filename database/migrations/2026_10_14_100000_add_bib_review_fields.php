<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identificación de dorsales a mano (docs/ESPECIFICACION.md §5, tarea
     * 1.11): quién confirmó, rechazó o puso cada dorsal, y qué fotos se
     * revisaron sin encontrar ninguno.
     */
    public function up(): void
    {
        Schema::table('bib_detections', function (Blueprint $table) {
            // El organizador o el admin que lo confirmó, rechazó o puso. Vacío: lo dejó así el OCR.
            $table->foreignId('reviewed_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });

        Schema::table('photos', function (Blueprint $table) {
            // Revisada sin dorsal visible (público, paisaje, espalda): sale de
            // las pendientes, pero sigue siendo no identificada para el competidor.
            $table->timestamp('bibs_reviewed_at')->nullable()->after('status');
            $table->foreignId('bibs_reviewed_by')->nullable()->after('bibs_reviewed_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bibs_reviewed_by');
            $table->dropColumn('bibs_reviewed_at');
        });

        Schema::table('bib_detections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn('reviewed_at');
        });
    }
};
