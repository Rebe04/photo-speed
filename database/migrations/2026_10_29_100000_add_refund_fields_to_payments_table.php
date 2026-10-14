<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pagos sobrantes (docs/ESPECIFICACION.md §9, tarea 1.18b): un pago
     * aprobado que no pagó su orden (un segundo pago de una orden ya pagada,
     * o un monto distinto al total) se devuelve a mano y queda registrado.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Lo que la pasarela dice que cobró al aprobarlo, en centavos: en
            // un monto distinto, `amount` no es lo que se devuelve.
            $table->unsignedBigInteger('charged_cents')->nullable()->after('amount');
            $table->string('charged_currency', 3)->nullable()->after('charged_cents');
            // Aprobado sin pagar su orden: hay que devolverlo (SurplusReason).
            $table->string('surplus_reason')->nullable()->after('checked_at');
            $table->timestamp('refund_due_at')->nullable()->after('surplus_reason');
            // La devolución, ya hecha a mano.
            $table->timestamp('refunded_at')->nullable()->after('refund_due_at');
            $table->foreignId('refunded_by')->nullable()->after('refunded_at')->constrained('users')->restrictOnDelete();
            $table->string('refund_reference')->nullable()->after('refunded_by');

            // Las devoluciones, primero las que falta hacer.
            $table->index(['refunded_at', 'refund_due_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payments ADD CONSTRAINT payments_refund_check CHECK (
                (refund_due_at IS NULL AND surplus_reason IS NULL AND refunded_at IS NULL)
                OR (refund_due_at IS NOT NULL AND surplus_reason IS NOT NULL AND (
                    refunded_at IS NULL AND refunded_by IS NULL AND refund_reference IS NULL
                    OR refunded_at IS NOT NULL AND refunded_by IS NOT NULL AND refund_reference IS NOT NULL
                ))
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_refund_check');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['refunded_at', 'refund_due_at']);
            $table->dropConstrainedForeignId('refunded_by');
            $table->dropColumn(['charged_cents', 'charged_currency', 'surplus_reason', 'refund_due_at', 'refunded_at', 'refund_reference']);
        });
    }
};
