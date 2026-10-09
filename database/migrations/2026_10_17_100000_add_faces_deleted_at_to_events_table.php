<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Borrado de los datos faciales del evento (1.11d). `faces_deleted_at`:
     * cuándo empezó; desde ahí el evento no registra caras ni identifica
     * dorsales por cara. `face_collection_deleted_at`: cuándo Rekognition
     * confirmó el borrado de la colección; mientras falte, el comando lo
     * vuelve a intentar.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('faces_deleted_at')->nullable()->after('bibs_identified_at');
            $table->timestamp('face_collection_deleted_at')->nullable()->after('faces_deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['faces_deleted_at', 'face_collection_deleted_at']);
        });
    }
};
