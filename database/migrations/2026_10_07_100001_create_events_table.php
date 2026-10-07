<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            // Sin cascada: un evento con ventas no puede desaparecer con su organizador.
            $table->foreignId('organizer_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->foreignId('sport_id')->constrained()->restrictOnDelete();
            $table->date('event_date');
            $table->string('city', 80);
            $table->string('venue', 120);

            // Portada: cover_path es la base de las versiones WebP
            // ({cover_path}-{ancho}.webp); cover_upload_path, la subida que
            // está procesando ProcessEventCover.
            $table->string('cover_path')->nullable();
            $table->unsignedInteger('cover_width')->nullable();
            $table->unsignedInteger('cover_height')->nullable();
            $table->string('cover_credit', 80)->nullable();
            $table->string('cover_status', 20)->nullable();
            $table->string('cover_upload_path')->nullable();

            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->boolean('has_minors')->default(false);
            $table->timestamps();

            $table->index(['status', 'event_date']);
            $table->index(['organizer_id', 'event_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
