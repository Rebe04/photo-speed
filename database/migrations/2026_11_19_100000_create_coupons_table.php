<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cupones de descuento, fase 1: los del superadmin (docs/ESPECIFICACION.md
     * §3.5, tarea 1.27). El descuento es sobre el total de la orden: queda en
     * la orden y repartido en sus ítems, y `orders.subtotal` pasa a ser lo que
     * se cobra (los precios menos el descuento).
     */
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            // En mayúsculas, sin espacios: el comprador lo escribe como quiera.
            $table->string('code', 40)->unique();
            // Quién pone el descuento: `platform` (la plataforma) o `shared`
            // (todos en proporción, el reparto de siempre sobre el precio con
            // descuento).
            $table->string('funding');
            // `percent` (en puntos básicos) o `fixed` (pesos enteros).
            $table->string('discount_type');
            $table->unsignedInteger('percent_bps')->nullable();
            $table->unsignedInteger('amount')->nullable();
            // Un evento, o todos (null).
            $table->foreignId('event_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            // Cuántas órdenes pagadas en total (null = sin límite) y por cuenta.
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_buyer')->default(1);
            // Código personal: solo sirve si la compra es de ese correo.
            $table->string('email')->nullable();
            // Para ver cuánto costó cada campaña («Patrocinador X»).
            $table->string('campaign', 80)->nullable()->index();
            // El código personal se le puede enviar por correo, con un
            // mensaje del superadmin; `{descuento}` se cambia por su valor.
            $table->text('message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamps();
        });

        // Porcentaje o monto, nunca los dos. El 100 % solo existe en los de la
        // plataforma; el compartido llega hasta el 99 % (§3.5).
        DB::statement(<<<'SQL'
            ALTER TABLE coupons ADD CONSTRAINT coupons_discount_check CHECK (
                (discount_type = 'percent' AND amount IS NULL AND percent_bps BETWEEN 1 AND 10000
                    AND (funding = 'platform' OR percent_bps <= 9900))
                OR (discount_type = 'fixed' AND percent_bps IS NULL AND amount >= 1)
            )
            SQL);
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_funding_check CHECK (funding IN ('platform', 'shared'))");
        DB::statement('ALTER TABLE coupons ADD CONSTRAINT coupons_uses_check CHECK (max_uses_per_buyer >= 1 AND (max_uses IS NULL OR max_uses >= 1))');

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('event_id')->constrained()->restrictOnDelete();
            // El descuento sobre el total; `subtotal` ya lo tiene restado.
            $table->unsignedInteger('discount')->default(0)->after('subtotal');

            $table->index(['coupon_id', 'status']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            // Su parte del descuento de la orden, según su precio: lo que se
            // cobra por el ítem es `price - discount` (§3.5).
            $table->unsignedInteger('discount')->default(0)->after('price');
        });

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_discount_check CHECK (discount <= price)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT IF EXISTS order_items_discount_check');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('discount');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['coupon_id', 'status']);
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn('discount');
        });

        Schema::dropIfExists('coupons');
    }
};
