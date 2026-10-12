<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cada intento de pagar una orden (docs/ESPECIFICACION.md §9, tarea
     * 1.14). La pasarela pide una referencia única por intento: si un PSE
     * falla, el comprador vuelve a pagar con otra.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('gateway');
            // La referencia que le damos a la pasarela, única por intento.
            $table->string('reference')->unique();
            // La transacción de la pasarela, cuando la conocemos.
            $table->string('transaction_id')->nullable();
            $table->string('status')->default('pending');
            // Pesos colombianos enteros: el subtotal de la orden al empezar.
            $table->unsignedInteger('amount');
            // El medio con el que pagó (NEQUI, PSE, CARD...), como lo dice la pasarela.
            $table->string('method')->nullable();
            // Lo último que dijo la pasarela de este intento, tal como llegó.
            $table->jsonb('payload')->nullable();
            // Hasta cuándo se puede empezar a pagar en la página de la pasarela.
            $table->timestamp('expires_at');
            // Última vez que se le preguntó a la pasarela (página de la orden y conciliación).
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'transaction_id']);
            $table->index('order_id');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
