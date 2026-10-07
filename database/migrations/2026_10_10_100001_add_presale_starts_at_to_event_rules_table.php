<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Apertura de la preventa del paquete (tarea 1.6b). Null: abre al
     * publicar el evento (Event::presaleStartsAt()).
     */
    public function up(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->timestamp('presale_starts_at')->nullable()->after('presale_package_price');
        });
    }

    public function down(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn('presale_starts_at');
        });
    }
};
