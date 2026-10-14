<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Retracto (docs/ESPECIFICACION.md §9, decisión 23, tarea 1.19c): el
     * comprador deshace una orden pagada si no descargó ninguna de sus fotos.
     * Las descargas quedan registradas para saberlo.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Cuándo la deshizo el comprador: la orden queda `refunded`.
            $table->timestamp('withdrawn_at')->nullable()->after('paid_at');
        });

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_withdrawn_check CHECK (withdrawn_at IS NULL OR status = 'refunded')");

        // La primera descarga de cada foto en cada orden que la cubre: con
        // una, la orden ya no se puede deshacer.
        Schema::create('photo_downloads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('photo_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');

            $table->unique(['order_id', 'photo_id']);
            $table->index('photo_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_downloads');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_withdrawn_check');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('withdrawn_at');
        });
    }
};
