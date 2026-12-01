<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            // El costo de transferencia de cada liquidación (§3.4, 1.39): un
            // porcentaje del pago, en puntos básicos, hasta un tope en pesos.
            $table->unsignedInteger('transfer_fee_bps')->default(200)->after('balance_hold_days');
            $table->unsignedInteger('transfer_fee_cap')->default(8000)->after('transfer_fee_bps');
        });

        Schema::table('payouts', function (Blueprint $table) {
            // Lo que se descontó de esta liquidación, fijo al prepararla. Se
            // transfiere `amount - transfer_fee`; las de antes, sin descuento.
            $table->unsignedInteger('transfer_fee')->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->dropColumn('transfer_fee');
        });

        Schema::table('platform_settings', function (Blueprint $table) {
            $table->dropColumn(['transfer_fee_bps', 'transfer_fee_cap']);
        });
    }
};
