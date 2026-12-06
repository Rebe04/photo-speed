<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Liquidaciones por corte (docs/ESPECIFICACION.md §3.4, tarea 1.42):
     * el 15 y el último día del mes, o con «Liquidar ahora», se crea de una
     * vez la liquidación de cada persona, con el resumen de lo que paga por
     * evento. Ya no hay días de retención: una parte entra al primer corte
     * después de que cierra la subida de su evento.
     */
    public function up(): void
    {
        Schema::create('settlement_runs', function (Blueprint $table) {
            $table->id();
            // scheduled (el automático), all («Liquidar ahora» general) o event.
            $table->string('kind');
            $table->foreignId('event_id')->nullable()->constrained()->restrictOnDelete();
            // Entran las partes de los eventos cuya subida cerró hasta aquí.
            $table->timestamp('cutoff_at');
            // Vacío en el automático.
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('payouts_count')->default(0);
            // Pesos colombianos enteros: la suma de sus liquidaciones, sin descontar el costo de transferencia.
            $table->unsignedInteger('amount')->default(0);
            // Personas con saldo que no se liquidaron: sin verificar o sin cuenta de pago.
            $table->unsignedInteger('skipped_count')->default(0);
            $table->timestamps();

            $table->index(['kind', 'created_at']);
        });

        DB::statement("ALTER TABLE settlement_runs ADD CONSTRAINT settlement_runs_event_check CHECK ((kind = 'event') = (event_id IS NOT NULL))");

        Schema::table('payouts', function (Blueprint $table) {
            // Vacío en las de antes de los cortes.
            $table->foreignId('settlement_run_id')->nullable()->after('beneficiary_id')->constrained()->restrictOnDelete();
            $table->index('settlement_run_id');
            // La del corte automático no la crea nadie.
            $table->foreignId('created_by')->nullable()->change();
        });

        // Un corte puede llegar antes de que se transfiera el anterior: una
        // persona puede tener varias por transferir. Las partes no se
        // reparten entre dos porque cada una guarda su liquidación.
        DB::statement('DROP INDEX payouts_one_draft');

        Schema::create('payout_lines', function (Blueprint $table) {
            $table->id();
            // Cancelar una liquidación borra su resumen.
            $table->foreignId('payout_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            // photographer u organizer: una persona puede ser las dos cosas en un evento.
            $table->string('beneficiary_type');
            $table->unsignedInteger('photos')->default(0);
            $table->unsignedInteger('packages')->default(0);
            // Con signo, como las partes del libro.
            $table->integer('amount');
            $table->timestamps();

            $table->unique(['payout_id', 'event_id', 'beneficiary_type']);
            $table->index('event_id');
        });

        // Sin días de retención: lo que no está en una liquidación queda
        // disponible al cerrar la subida de su evento, o al venderse si ya
        // había cerrado (LedgerAvailability).
        DB::update(<<<'SQL'
            UPDATE ledger_entries SET
                available_at = GREATEST(event_rules.upload_deadline, COALESCE(orders.paid_at, ledger_entries.created_at)),
                status = CASE
                    WHEN GREATEST(event_rules.upload_deadline, COALESCE(orders.paid_at, ledger_entries.created_at)) <= NOW() THEN 'available'
                    ELSE 'pending'
                END,
                updated_at = NOW()
            FROM order_items, orders, event_rules
            WHERE order_items.id = ledger_entries.order_item_id
                AND orders.id = order_items.order_id
                AND event_rules.event_id = orders.event_id
                AND ledger_entries.payout_id IS NULL
                AND ledger_entries.status <> 'paid'
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_lines');

        // Volver a un borrador por persona: si alguien tiene dos, falla aquí.
        DB::statement("CREATE UNIQUE INDEX payouts_one_draft ON payouts (beneficiary_id) WHERE status = 'draft'");

        Schema::table('payouts', function (Blueprint $table) {
            $table->dropIndex(['settlement_run_id']);
            $table->dropConstrainedForeignId('settlement_run_id');
        });

        Schema::dropIfExists('settlement_runs');
    }
};
