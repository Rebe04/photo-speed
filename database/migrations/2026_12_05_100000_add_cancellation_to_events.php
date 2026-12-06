<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El superadmin cancela un evento publicado que el organizador canceló
        // (§4.1, 1.41). Si ya tiene fotos u órdenes no se borra: queda
        // `cancelled`, con quién, cuándo y por qué.
        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('published_at');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->restrictOnDelete();
            $table->string('cancellation_reason', 500)->nullable()->after('cancelled_by');
        });

        // Cancelarlo (CancelEvent) llena los tres; un evento sin cancelar no
        // tiene ninguno.
        DB::statement(<<<'SQL'
            ALTER TABLE events ADD CONSTRAINT events_cancelled_check CHECK (
                (status <> 'cancelled' AND cancelled_at IS NULL AND cancelled_by IS NULL AND cancellation_reason IS NULL)
                OR (status = 'cancelled' AND cancelled_at IS NOT NULL AND cancelled_by IS NOT NULL AND cancellation_reason IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE events DROP CONSTRAINT events_cancelled_check');

        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancellation_reason']);
        });
    }
};
