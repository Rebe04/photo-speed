<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Liquidaciones (docs/ESPECIFICACION.md §3.4 y §7, tarea 1.18): lo que
     * el admin le transfiere a mano a un fotógrafo u organizador, con las
     * partes del libro que paga.
     */
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            // Un usuario, con todos sus roles: tiene una sola cuenta de pago.
            $table->foreignId('beneficiary_id')->constrained('users')->restrictOnDelete();
            // Pesos colombianos enteros: la suma de sus partes del libro.
            $table->unsignedInteger('amount');
            $table->string('method');
            // Copia cifrada de la cuenta de pago al preparar la liquidación:
            // a dónde se transfirió, aunque el usuario la cambie después.
            $table->text('destination');
            // La referencia de la transferencia o del envío por Nequi.
            $table->string('reference')->nullable();
            $table->string('status')->default('draft');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payouts ADD CONSTRAINT payouts_paid_check CHECK (
                (status = 'draft' AND paid_at IS NULL AND paid_by IS NULL)
                OR (status = 'paid' AND paid_at IS NOT NULL AND paid_by IS NOT NULL AND reference IS NOT NULL)
            )
            SQL);
        DB::statement('ALTER TABLE payouts ADD CONSTRAINT payouts_amount_check CHECK (amount > 0)');

        // Un borrador a la vez por beneficiario: las partes no se reparten entre dos.
        DB::statement("CREATE UNIQUE INDEX payouts_one_draft ON payouts (beneficiary_id) WHERE status = 'draft'");

        Schema::table('ledger_entries', function (Blueprint $table) {
            // La liquidación que la paga, o el borrador que la reservó.
            $table->foreignId('payout_id')->nullable()->after('available_at')->constrained()->restrictOnDelete();

            // Postgres no indexa las llaves foráneas: pagar o cancelar busca por liquidación.
            $table->index('payout_id');
            // El libro y los saldos de una persona (Finanzas).
            $table->index('beneficiary_id');
            // ledger:release, cada hora.
            $table->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->dropIndex(['status', 'available_at']);
            $table->dropIndex(['beneficiary_id']);
            $table->dropIndex(['payout_id']);
            $table->dropConstrainedForeignId('payout_id');
        });

        Schema::dropIfExists('payouts');
    }
};
