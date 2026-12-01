<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            // El paquete solo se vende si cubre al menos estas fotos (§3.3,
            // 1.40): con menos, sus fotos sueltas salen más baratas. Los
            // eventos que ya existen quedan con 4, como los nuevos.
            $table->unsignedSmallInteger('package_min_photos')->default(4)->after('presale_ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn('package_min_photos');
        });
    }
};
