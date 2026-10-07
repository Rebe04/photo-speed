<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\OrganizerProfileStatus;
use App\Enums\PayoutMethod;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use LogicException;

/**
 * Datos de demostración, solo en local. Es el único lugar donde se crean:
 * las rutas reales nunca muestran datos inventados.
 *
 * Hoy crea una cuenta por rol (contraseña «password»), con sus perfiles y
 * cuentas de pago, más dos pendientes para la cola de verificaciones del
 * admin. Se amplía a medida que existan las tablas: eventos (1.4), fotos
 * (1.9), órdenes (1.13) y ventas (1.15). Las pantallas de /styleguide no lo
 * necesitan: leen el manifiesto de public/demo (php artisan demo:build).
 */
class DemoSeeder extends Seeder
{
    /**
     * @var list<array{name: string, email: string, roles: list<Role>, document?: string}>
     */
    private const array ACCOUNTS = [
        ['name' => 'Fotógrafo de prueba', 'email' => 'fotografo@example.com', 'roles' => [Role::Athlete, Role::Photographer], 'document' => '1020304050'],
        ['name' => 'Atleta de prueba', 'email' => 'test@example.com', 'roles' => [Role::Athlete]],
        ['name' => 'Organizador de prueba', 'email' => 'organizador@example.com', 'roles' => [Role::Athlete, Role::Organizer], 'document' => '43123456'],
        ['name' => 'Admin de prueba', 'email' => 'admin@example.com', 'roles' => [Role::Athlete, Role::Admin]],
        ['name' => 'Fotógrafa por verificar', 'email' => 'fotografa.nueva@example.com', 'roles' => [Role::Athlete, Role::Photographer], 'document' => '1036123456'],
        ['name' => 'Solicitante de prueba', 'email' => 'solicitud@example.com', 'roles' => [Role::Athlete], 'document' => '71234567'],
    ];

    public function run(): void
    {
        if (! app()->isLocal()) {
            throw new LogicException('DemoSeeder solo corre en local.');
        }

        $users = [];

        foreach (self::ACCOUNTS as $account) {
            $user = User::where('email', $account['email'])->first()
                ?? User::factory()->create(['name' => $account['name'], 'email' => $account['email']]);

            $user->syncRoles($account['roles']);

            if (isset($account['document'])) {
                $user->update([
                    'phone' => '3001234567',
                    'document_type' => DocumentType::CitizenshipCard,
                    'document_number' => $account['document'],
                ]);
            }

            $users[$account['email']] = $user;
        }

        $this->photographer($users['fotografo@example.com'], verified: true);
        $this->photographer($users['fotografa.nueva@example.com'], verified: false);

        $this->organizer($users['organizador@example.com'], 'Club Corredores del Valle', '900123456-8', OrganizerProfileStatus::Approved);
        $this->organizer($users['solicitud@example.com'], 'Liga de Ciclismo de Antioquia', '800197268-4', OrganizerProfileStatus::Pending);
    }

    private function photographer(User $user, bool $verified): void
    {
        $user->photographerProfile()->updateOrCreate([], [
            'display_name' => $user->name,
            'bio' => 'Fotografía de running y ciclismo en el Valle de Aburrá.',
            'instagram' => 'fotosdeportivas',
            'city' => 'Medellín',
        ])->forceFill(['verified_at' => $verified ? now() : null])->save();

        $user->payoutAccount()->updateOrCreate([], [
            'method' => PayoutMethod::Nequi,
            'details' => [
                'phone' => '3001234567',
                ...$this->holder($user),
            ],
        ]);
    }

    private function organizer(User $user, string $organization, string $nit, OrganizerProfileStatus $status): void
    {
        $profile = $user->organizerProfile()->firstOrNew();
        $profile->fill(['organization_name' => $organization, 'nit' => $nit]);
        $profile->status = $status;
        $profile->verified_at = $status === OrganizerProfileStatus::Approved ? now() : null;
        $profile->save();

        if ($status === OrganizerProfileStatus::Approved) {
            $user->payoutAccount()->updateOrCreate([], [
                'method' => PayoutMethod::BankTransfer,
                'details' => [
                    'bank' => 'bancolombia',
                    'account_type' => 'savings',
                    'account_number' => '04512345678',
                    ...$this->holder($user),
                ],
            ]);
        }
    }

    /**
     * @return array{holder_name: string, holder_document_type: string, holder_document_number: string}
     */
    private function holder(User $user): array
    {
        return [
            'holder_name' => $user->name,
            'holder_document_type' => $user->document_type->value,
            'holder_document_number' => (string) $user->document_number,
        ];
    }
}
