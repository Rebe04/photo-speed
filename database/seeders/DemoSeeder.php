<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use LogicException;

/**
 * Datos de demostración, solo en local. Es el único lugar donde se crean:
 * las rutas reales nunca muestran datos inventados.
 *
 * Hoy crea una cuenta por rol (contraseña «password»). Se amplía a medida que
 * existan las tablas: eventos (1.4), fotos (1.9), órdenes (1.13) y ventas
 * (1.15). Las pantallas de /styleguide no lo necesitan: leen el manifiesto de
 * public/demo (php artisan demo:build).
 */
class DemoSeeder extends Seeder
{
    /**
     * @var list<array{name: string, email: string, roles: list<Role>}>
     */
    private const array ACCOUNTS = [
        ['name' => 'Fotógrafo de prueba', 'email' => 'fotografo@example.com', 'roles' => [Role::Athlete, Role::Photographer]],
        ['name' => 'Atleta de prueba', 'email' => 'test@example.com', 'roles' => [Role::Athlete]],
        ['name' => 'Organizador de prueba', 'email' => 'organizador@example.com', 'roles' => [Role::Athlete, Role::Organizer]],
    ];

    public function run(): void
    {
        if (! app()->isLocal()) {
            throw new LogicException('DemoSeeder solo corre en local.');
        }

        foreach (self::ACCOUNTS as $account) {
            $user = User::where('email', $account['email'])->first()
                ?? User::factory()->create(['name' => $account['name'], 'email' => $account['email']]);

            $user->syncRoles($account['roles']);
        }
    }
}
