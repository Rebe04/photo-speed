<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Una sola fila: la configuración global que edita el admin
     * (docs/ESPECIFICACION.md §3.1 y §8). Los valores iniciales son
     * literales a propósito: la migración no depende del código.
     */
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            // Comisión de la plataforma sobre el neto de cada venta.
            $table->unsignedSmallInteger('platform_fee_bps');
            // Tope de la comisión que cada organizador fija en su evento.
            $table->unsignedSmallInteger('max_organizer_fee_bps');
            $table->timestamps();
        });

        DB::table('platform_settings')->insert([
            'platform_fee_bps' => 1500,
            'max_organizer_fee_bps' => 800,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
