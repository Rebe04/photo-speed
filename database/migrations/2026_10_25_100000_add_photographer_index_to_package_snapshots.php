<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los paneles de ventas (1.17) buscan las fotos vendidas de cada fotógrafo
 * en el reparto de los paquetes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('package_snapshots', function (Blueprint $table) {
            $table->index('photographer_id');
        });
    }

    public function down(): void
    {
        Schema::table('package_snapshots', function (Blueprint $table) {
            $table->dropIndex(['photographer_id']);
        });
    }
};
