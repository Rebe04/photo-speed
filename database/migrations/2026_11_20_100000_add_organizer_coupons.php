<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Los cupones del organizador (docs/ESPECIFICACION.md §3.5, tarea 1.27b):
 *
 * - `event_rules.max_shared_discount_bps`: el descuento compartido máximo
 *   del evento; null = sin compartido normal.
 * - `event_photographers.shared_discount_bps`: el máximo que aceptó el
 *   fotógrafo, y cuándo. Si el organizador lo sube, debe aceptarlo de nuevo.
 * - `order_items.organizer_cost` y `photographers_cost`: lo que el organizador
 *   y los fotógrafos pusieron del descuento en ese ítem, frente a lo que
 *   habrían ganado a precio completo, para mostrarles cuánto les costó.
 * - Los tipos nuevos de cupón en `coupons.funding`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            $table->unsignedInteger('max_shared_discount_bps')->nullable()->after('organizer_fee_bps');
        });

        DB::statement('ALTER TABLE event_rules ADD CONSTRAINT event_rules_max_shared_discount_check CHECK (max_shared_discount_bps IS NULL OR max_shared_discount_bps BETWEEN 1 AND 9900)');

        Schema::table('event_photographers', function (Blueprint $table) {
            $table->unsignedInteger('shared_discount_bps')->nullable()->after('guidelines_accepted_at');
            $table->timestamp('shared_discount_accepted_at')->nullable()->after('shared_discount_bps');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('organizer_cost')->default(0)->after('discount');
            $table->unsignedInteger('photographers_cost')->default(0)->after('organizer_cost');
        });

        DB::statement('ALTER TABLE coupons DROP CONSTRAINT coupons_funding_check');
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_funding_check CHECK (funding IN ('platform', 'shared', 'organizer', 'event_shared'))");
        // Los del organizador son siempre de un evento.
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_organizer_event_check CHECK (funding IN ('platform', 'shared') OR event_id IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE coupons DROP CONSTRAINT IF EXISTS coupons_organizer_event_check');
        DB::statement('ALTER TABLE coupons DROP CONSTRAINT coupons_funding_check');
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_funding_check CHECK (funding IN ('platform', 'shared'))");

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['organizer_cost', 'photographers_cost']);
        });

        Schema::table('event_photographers', function (Blueprint $table) {
            $table->dropColumn(['shared_discount_bps', 'shared_discount_accepted_at']);
        });

        DB::statement('ALTER TABLE event_rules DROP CONSTRAINT IF EXISTS event_rules_max_shared_discount_check');

        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn('max_shared_discount_bps');
        });
    }
};
