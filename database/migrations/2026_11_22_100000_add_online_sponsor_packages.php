<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El organizador compra los paquetes de su evento patrocinado
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28b):
 *
 * - `platform_settings`: los precios de los paquetes (precio base por foto,
 *   el mínimo que se queda la plataforma por foto, el mínimo de «Arma tu
 *   cupo» y los predefinidos con su descuento), si se aceptan
 *   transferencias y a qué cuenta.
 * - `sponsor_packages`: su estado (esperando pago, en revisión, aprobado,
 *   rechazado o vencido), de dónde vino, el precio con que se cotizó, el
 *   comprobante de la transferencia y su revisión.
 * - `payments`: un intento de pago es de una orden o de un paquete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->unsignedInteger('sponsored_photo_price')->default(700);
            $table->unsignedInteger('sponsored_min_photo_net')->default(580);
            $table->unsignedInteger('sponsored_min_photos')->default(200);
            $table->json('sponsored_tiers')->nullable();
            $table->boolean('sponsored_accepts_transfers')->default(true);
            // A qué cuenta transfiere el organizador: lo escribe el admin.
            $table->text('sponsored_transfer_instructions')->nullable();
        });

        DB::table('platform_settings')->update(['sponsored_tiers' => json_encode([
            ['photos' => 1000, 'discount_bps' => 500],
            ['photos' => 2500, 'discount_bps' => 1000],
            ['photos' => 5000, 'discount_bps' => 1500],
        ])]);

        Schema::table('sponsor_packages', function (Blueprint $table) {
            $table->string('status')->default('approved')->after('reference');
            $table->string('source')->default('admin')->after('status');
            $table->unsignedInteger('discount_bps')->default(0)->after('source');
            $table->string('receipt_path')->nullable()->after('discount_bps');
            $table->string('rejection_reason')->nullable()->after('receipt_path');
            $table->foreignId('reviewed_by')->nullable()->after('rejection_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->timestamp('approved_at')->nullable()->after('reviewed_at');
        });

        DB::statement('UPDATE sponsor_packages SET approved_at = created_at');
        DB::statement('ALTER TABLE sponsor_packages DROP CONSTRAINT sponsor_packages_method_check');
        DB::statement("ALTER TABLE sponsor_packages ADD CONSTRAINT sponsor_packages_method_check CHECK (method IN ('transfer', 'nequi', 'cash', 'online', 'agreed'))");
        DB::statement("ALTER TABLE sponsor_packages ADD CONSTRAINT sponsor_packages_status_check CHECK (status IN ('awaiting_payment', 'in_review', 'approved', 'rejected', 'expired'))");
        DB::statement("ALTER TABLE sponsor_packages ADD CONSTRAINT sponsor_packages_source_check CHECK (source IN ('admin', 'online', 'transfer'))");

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('sponsor_package_id')->nullable()->after('order_id')->index()->constrained()->restrictOnDelete();
        });

        DB::statement('ALTER TABLE payments ALTER COLUMN order_id DROP NOT NULL');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_payable_check CHECK ((order_id IS NULL) <> (sponsor_package_id IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_payable_check');
        DB::table('payments')->whereNull('order_id')->delete();
        DB::statement('ALTER TABLE payments ALTER COLUMN order_id SET NOT NULL');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sponsor_package_id');
        });

        DB::statement('ALTER TABLE sponsor_packages DROP CONSTRAINT IF EXISTS sponsor_packages_status_check');
        DB::statement('ALTER TABLE sponsor_packages DROP CONSTRAINT IF EXISTS sponsor_packages_source_check');
        DB::statement('ALTER TABLE sponsor_packages DROP CONSTRAINT sponsor_packages_method_check');
        DB::statement("ALTER TABLE sponsor_packages ADD CONSTRAINT sponsor_packages_method_check CHECK (method IN ('transfer', 'nequi', 'cash'))");

        Schema::table('sponsor_packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['status', 'source', 'discount_bps', 'receipt_path', 'rejection_reason', 'reviewed_at', 'approved_at']);
        });

        Schema::table('platform_settings', function (Blueprint $table) {
            $table->dropColumn(['sponsored_photo_price', 'sponsored_min_photo_net', 'sponsored_min_photos', 'sponsored_tiers', 'sponsored_accepts_transfers', 'sponsored_transfer_instructions']);
        });
    }
};
