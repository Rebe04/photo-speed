<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lo que sale de una orden pagada (docs/ESPECIFICACION.md §3.2, §3.3 y
     * §7, tarea 1.15): los derechos de descarga, las fotos con que se
     * reparte cada paquete y el libro contable.
     */
    public function up(): void
    {
        Schema::create('entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            // Respaldo: el correo con el que se compró, aunque la cuenta cambie el suyo.
            $table->string('buyer_email');
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->foreignId('photo_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('bib_number')->nullable();
            $table->foreignId('face_person_id')->nullable()->constrained('face_people')->restrictOnDelete();
            // Un derecho por ítem pagado: crearlo otra vez no hace nada.
            $table->foreignId('order_item_id')->unique()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['buyer_id', 'event_id']);
            $table->index(['event_id', 'face_person_id']);
        });

        // Como en order_items: una foto lleva su foto; un paquete, un dorsal o una persona.
        DB::statement(<<<'SQL'
            ALTER TABLE entitlements ADD CONSTRAINT entitlements_owner_check CHECK (
                (type = 'photo' AND photo_id IS NOT NULL AND bib_number IS NULL AND face_person_id IS NULL)
                OR (type = 'package' AND photo_id IS NULL AND ((bib_number IS NULL) <> (face_person_id IS NULL)))
            )
            SQL);

        // Fotos de un paquete por cara, copiadas antes de borrar las caras (1.11d).
        Schema::create('entitlement_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entitlement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('photo_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['entitlement_id', 'photo_id']);
            $table->index('photo_id');
        });

        // Las fotos con que se repartió un paquete entre sus fotógrafos (§3.3).
        Schema::create('package_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('photo_id')->constrained()->restrictOnDelete();
            $table->foreignId('photographer_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['order_item_id', 'photo_id']);
            $table->index('photo_id');
        });

        Schema::table('order_items', function (Blueprint $table) {
            // Paquete: cuándo se repartió la parte de los fotógrafos (§3.3).
            $table->timestamp('settled_at')->nullable();
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->string('beneficiary_type');
            // Vacío para la plataforma y para la parte de los fotógrafos de
            // un paquete que todavía no se reparte.
            $table->foreignId('beneficiary_id')->nullable()->constrained('users')->restrictOnDelete();
            // Pesos colombianos enteros. Con signo: una devolución resta (1.18).
            $table->integer('amount');
            $table->string('status')->default('pending');
            // Desde cuándo se puede liquidar: los días de retención después del pago (§3.4).
            $table->timestamp('available_at');
            $table->timestamps();

            $table->index('order_item_id');
            $table->index(['beneficiary_type', 'beneficiary_id', 'status']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_beneficiary_check CHECK (
                (beneficiary_type = 'platform' AND beneficiary_id IS NULL)
                OR (beneficiary_type = 'organizer' AND beneficiary_id IS NOT NULL)
                OR beneficiary_type = 'photographer'
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('settled_at');
        });

        Schema::dropIfExists('package_snapshots');
        Schema::dropIfExists('entitlement_photos');
        Schema::dropIfExists('entitlements');
    }
};
