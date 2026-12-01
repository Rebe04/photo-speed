<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * La cara manda y el dorsal solo busca (docs/ESPECIFICACION.md §3.3,
     * tarea 1.36): el paquete de una persona guarda también su dorsal, el
     * que eligió al comprar o el que la cara le dio, para cubrir las fotos
     * de ese dorsal leído sin cara. Un paquete sigue siendo de un dorsal o
     * de una persona, y ahora puede ser de los dos.
     */
    public function up(): void
    {
        self::ownerChecks('(bib_number IS NOT NULL OR face_person_id IS NOT NULL)');
    }

    /**
     * Falla si ya hay paquetes con dorsal y persona: no se sabe cuál quitar.
     */
    public function down(): void
    {
        self::ownerChecks('((bib_number IS NULL) <> (face_person_id IS NULL))');
    }

    private static function ownerChecks(string $package): void
    {
        foreach (['order_items', 'entitlements'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_owner_check");
            DB::statement(<<<SQL
                ALTER TABLE {$table} ADD CONSTRAINT {$table}_owner_check CHECK (
                    (type = 'photo' AND photo_id IS NOT NULL AND bib_number IS NULL AND face_person_id IS NULL)
                    OR (type = 'package' AND photo_id IS NULL AND {$package})
                )
                SQL);
        }
    }
};
