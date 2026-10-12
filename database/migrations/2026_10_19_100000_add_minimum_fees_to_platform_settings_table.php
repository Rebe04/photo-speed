<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Comisión mínima de la plataforma por foto y por paquete, en pesos
     * (docs/ESPECIFICACION.md §3.1 y §12, decisión 21). De ella sale el
     * precio mínimo de cada evento.
     */
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->unsignedInteger('min_photo_fee')->default(1500)->after('max_organizer_fee_bps');
            $table->unsignedInteger('min_package_fee')->default(4500)->after('min_photo_fee');
        });
    }

    public function down(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->dropColumn(['min_photo_fee', 'min_package_fee']);
        });
    }
};
