<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La preventa solo con fotos (docs/ESPECIFICACION.md §3.1 y §3.3, tarea
     * 1.15c):
     *
     * - La preventa abre con la primera foto del evento y cierra con la
     *   subida: el organizador ya no elige su periodo.
     * - Ya no se venden paquetes sin fotos, así que no hay cómo resolverlos
     *   ni devolverlos (1.15b).
     * - Cada paquete guarda las fotos que cubría al confirmar la orden.
     */
    public function up(): void
    {
        // Un paquete que ya pasó por la 1.15b (resuelto, devuelto o con dorsal
        // y persona a la vez) dejó asientos que esta migración no sabe
        // deshacer: se revisa a mano antes de seguir.
        $resolved = DB::table('entitlements')
            ->whereNotNull('resolution')
            ->orWhereNotNull('refund_amount')
            ->orWhere(fn ($query) => $query->whereNotNull('bib_number')->whereNotNull('face_person_id'))
            ->count();

        if ($resolved > 0) {
            throw new RuntimeException("{$resolved} package entitlements went through the empty package flow (1.15b): settle them by hand before migrating.");
        }

        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn(['presale_starts_at', 'presale_ends_at']);
        });

        Schema::table('entitlements', function (Blueprint $table) {
            $table->dropColumn(['resolution', 'resolved_at', 'refund_amount']);
        });

        // Un paquete vuelve a ser de un dorsal o de una persona, no de los
        // dos: solo el selfie del paquete sin fotos los juntaba.
        self::ownerCheck('((bib_number IS NULL) <> (face_person_id IS NULL))');

        // Al pagarse, pasan a las entitlement_photos de su derecho.
        Schema::create('order_item_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('photo_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['order_item_id', 'photo_id']);
            $table->index('photo_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_photos');

        self::ownerCheck('(bib_number IS NOT NULL OR face_person_id IS NOT NULL)');

        Schema::table('entitlements', function (Blueprint $table) {
            $table->string('resolution')->nullable()->after('order_item_id');
            $table->timestamp('resolved_at')->nullable()->after('resolution');
            $table->unsignedInteger('refund_amount')->nullable()->after('resolved_at');
        });

        Schema::table('event_rules', function (Blueprint $table) {
            $table->timestamp('presale_starts_at')->nullable()->after('presale_package_price');
            $table->timestamp('presale_ends_at')->nullable()->after('presale_starts_at');
        });
    }

    private static function ownerCheck(string $package): void
    {
        DB::statement('ALTER TABLE entitlements DROP CONSTRAINT entitlements_owner_check');
        DB::statement(<<<SQL
            ALTER TABLE entitlements ADD CONSTRAINT entitlements_owner_check CHECK (
                (type = 'photo' AND photo_id IS NOT NULL AND bib_number IS NULL AND face_person_id IS NULL)
                OR (type = 'package' AND photo_id IS NULL AND {$package})
            )
            SQL);
    }
};
