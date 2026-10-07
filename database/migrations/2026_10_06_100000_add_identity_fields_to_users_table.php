<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nullable: las cuentas creadas en el checkout solo tienen correo. Los
     * fotógrafos y organizadores los completan en su perfil.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('document_type', 20)->nullable()->after('phone');
            $table->string('document_number', 20)->nullable()->after('document_type');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'document_type', 'document_number']);
        });
    }
};
