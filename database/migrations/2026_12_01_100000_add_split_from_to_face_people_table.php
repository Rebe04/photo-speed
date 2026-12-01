<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('face_people', function (Blueprint $table) {
            // La persona de la que se separaron estas caras (1.37): con ella
            // se pueden volver a unir. Se vacía si esa persona se borra.
            $table->foreignId('split_from_id')->nullable()->after('bib_assigned_at')->constrained('face_people')->nullOnDelete();
            $table->foreignId('split_by')->nullable()->after('split_from_id')->constrained('users')->nullOnDelete();
            $table->timestamp('split_at')->nullable()->after('split_by');

            $table->index('split_from_id');
        });
    }

    public function down(): void
    {
        Schema::table('face_people', function (Blueprint $table) {
            $table->dropIndex(['split_from_id']);
            $table->dropConstrainedForeignId('split_by');
            $table->dropConstrainedForeignId('split_from_id');
            $table->dropColumn('split_at');
        });
    }
};
