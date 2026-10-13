<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Solicitar el rol de fotógrafo desde la cuenta y postularse para la
 * verificación (docs/ESPECIFICACION.md §2.2, tarea 1.3b).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Los términos para fotógrafos que aceptó, al registrarse como fotógrafo o al pedir el rol.
        Schema::table('users', function (Blueprint $table) {
            $table->string('photographer_terms_version')->nullable()->after('terms_accepted_at');
            $table->timestamp('photographer_terms_accepted_at')->nullable()->after('photographer_terms_version');
        });

        // La postulación: cuándo la envió a revisión y por qué se rechazó.
        Schema::table('photographer_profiles', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('city');
            $table->text('rejection_reason')->nullable()->after('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('photographer_profiles', function (Blueprint $table) {
            $table->dropColumn(['submitted_at', 'rejection_reason']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['photographer_terms_version', 'photographer_terms_accepted_at']);
        });
    }
};
