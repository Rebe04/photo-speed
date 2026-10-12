<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Órdenes de compra (docs/ESPECIFICACION.md §7, tarea 1.13). Cada orden
     * es de un solo evento y nace pendiente; la pasarela la cobra en la 1.14.
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            // Respaldo: el correo con el que se compró, aunque la cuenta cambie el suyo.
            $table->string('buyer_email');
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('pending')->index();
            // Pesos colombianos enteros: la suma de los ítems.
            $table->unsignedInteger('subtotal');
            // La pasarela y su referencia, y su comisión real (1.14).
            $table->string('gateway')->nullable();
            $table->string('gateway_reference')->nullable()->unique();
            $table->unsignedInteger('gateway_fee')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['buyer_id', 'event_id']);
            $table->index('event_id');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->foreignId('photo_id')->nullable()->constrained()->restrictOnDelete();
            // Paquete por dorsal (bib_number) o por cara (face_person_id), §3.3.
            $table->string('bib_number')->nullable();
            $table->foreignId('face_person_id')->nullable()->constrained('face_people')->restrictOnDelete();
            $table->unsignedInteger('price');
            $table->timestamps();

            $table->index('order_id');
            $table->index('photo_id');
            $table->index('face_person_id');
        });

        // Una foto lleva su foto; un paquete, un dorsal o una persona, nunca los dos.
        DB::statement(<<<'SQL'
            ALTER TABLE order_items ADD CONSTRAINT order_items_owner_check CHECK (
                (type = 'photo' AND photo_id IS NOT NULL AND bib_number IS NULL AND face_person_id IS NULL)
                OR (type = 'package' AND photo_id IS NULL AND ((bib_number IS NULL) <> (face_person_id IS NULL)))
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
