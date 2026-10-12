<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Los enlaces para entrar sin contraseña ya usados (docs/ESPECIFICACION.md
     * §4.3, tarea 1.16). Cada enlace sirve una vez: el hash de su `nonce` es
     * único. En la base y no en la caché, para que vaciarla no los reviva.
     * Se borran cuando el enlace vence (`model:prune`).
     */
    public function up(): void
    {
        Schema::create('login_link_uses', function (Blueprint $table) {
            $table->string('nonce_hash', 64)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_link_uses');
    }
};
