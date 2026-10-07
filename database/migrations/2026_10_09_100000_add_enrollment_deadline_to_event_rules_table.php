<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cierre de inscripciones de fotógrafos (tarea 1.6). Null: el día antes
     * del evento, hasta la medianoche (Event::enrollmentClosesAt()).
     */
    public function up(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->timestamp('enrollment_deadline')->nullable()->after('enrollment_mode');
        });
    }

    public function down(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn('enrollment_deadline');
        });
    }
};
