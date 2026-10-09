<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La identificación por cara (1.11c) corre por evento: cuándo se pidió
     * la última vez y cuándo empezó la última vuelta que terminó. Si se pidió
     * después y el job se perdió, `photos:requeue-stuck` lo vuelve a encolar.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('bibs_identification_requested_at')->nullable()->after('has_minors');
            $table->timestamp('bibs_identified_at')->nullable()->after('bibs_identification_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['bibs_identification_requested_at', 'bibs_identified_at']);
        });
    }
};
