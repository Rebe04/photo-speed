<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El paquete sin fotos (docs/ESPECIFICACION.md §3.3, tarea 1.15b): cómo
     * se resolvió y, si se devolvió, cuánto.
     *
     * Un paquete del dorsal que el selfie encontró queda con el dorsal que
     * se compró y con la persona del selfie: la restricción deja los dos.
     */
    public function up(): void
    {
        Schema::table('entitlements', function (Blueprint $table) {
            $table->string('resolution')->nullable()->after('order_item_id');
            $table->timestamp('resolved_at')->nullable()->after('resolution');
            $table->unsignedInteger('refund_amount')->nullable()->after('resolved_at');
        });

        DB::statement('ALTER TABLE entitlements DROP CONSTRAINT entitlements_owner_check');
        DB::statement(<<<'SQL'
            ALTER TABLE entitlements ADD CONSTRAINT entitlements_owner_check CHECK (
                (type = 'photo' AND photo_id IS NOT NULL AND bib_number IS NULL AND face_person_id IS NULL)
                OR (type = 'package' AND photo_id IS NULL AND (bib_number IS NOT NULL OR face_person_id IS NOT NULL))
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE entitlements DROP CONSTRAINT entitlements_owner_check');
        DB::statement(<<<'SQL'
            ALTER TABLE entitlements ADD CONSTRAINT entitlements_owner_check CHECK (
                (type = 'photo' AND photo_id IS NOT NULL AND bib_number IS NULL AND face_person_id IS NULL)
                OR (type = 'package' AND photo_id IS NULL AND ((bib_number IS NULL) <> (face_person_id IS NULL)))
            )
            SQL);

        Schema::table('entitlements', function (Blueprint $table) {
            $table->dropColumn(['resolution', 'resolved_at', 'refund_amount']);
        });
    }
};
