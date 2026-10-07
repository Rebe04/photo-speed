<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lista inicial. El admin la amplía desde el panel (Admin → Deportes).
     * Los valores son literales a propósito: la migración no depende del
     * código de la aplicación.
     *
     * @var array<string, string>
     */
    private array $sports = [
        'running' => 'Running',
        'trail-running' => 'Trail running',
        'ciclismo-de-ruta' => 'Ciclismo de ruta',
        'ciclismo-de-montana' => 'Ciclismo de montaña',
        'triatlon' => 'Triatlón',
        'natacion' => 'Natación',
        'patinaje' => 'Patinaje',
        'futbol' => 'Fútbol',
        'otro' => 'Otro',
    ];

    public function up(): void
    {
        Schema::create('sports', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('slug', 60)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('sports')->insert(array_map(
            fn (string $slug, string $name): array => [
                'name' => $name,
                'slug' => $slug,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            array_keys($this->sports),
            $this->sports,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('sports');
    }
};
