<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El dorsal que el organizador o el admin le asignó a una persona
     * (docs/ESPECIFICACION.md §5.1, tarea 1.35). La identificación por cara
     * lo toma como evidencia absoluta.
     */
    public function up(): void
    {
        Schema::table('face_people', function (Blueprint $table) {
            // Sin ceros a la izquierda (BibNumber::normalize()). Un mismo
            // dorsal puede estar en varias personas (un dorsal repetido).
            $table->string('assigned_bib_number', 10)->nullable()->after('bib_number');
            $table->foreignId('bib_assigned_by')->nullable()->after('assigned_bib_number')->constrained('users')->nullOnDelete();
            $table->timestamp('bib_assigned_at')->nullable()->after('bib_assigned_by');
        });
    }

    public function down(): void
    {
        Schema::table('face_people', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bib_assigned_by');
            $table->dropColumn(['assigned_bib_number', 'bib_assigned_at']);
        });
    }
};
