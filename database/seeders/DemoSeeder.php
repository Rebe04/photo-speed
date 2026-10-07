<?php

namespace Database\Seeders;

use App\Enums\CoverStatus;
use App\Enums\DocumentType;
use App\Enums\EnrollmentMode;
use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Enums\OrganizerProfileStatus;
use App\Enums\PayoutMethod;
use App\Enums\Role;
use App\Jobs\ProcessEventCover;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\PlatformSetting;
use App\Models\Sport;
use App\Models\User;
use App\Support\Demo\DemoCatalog;
use App\Support\EventCover;
use App\Support\Media;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Datos de demostración, solo en local. Es el único lugar donde se crean:
 * las rutas reales nunca muestran datos inventados.
 *
 * Hoy crea una cuenta por rol (contraseña «password»), con sus perfiles y
 * cuentas de pago, más dos pendientes para la cola de verificaciones del
 * admin, y dos eventos del organizador: uno publicado con sus reglas y el
 * fotógrafo verificado inscrito, y un borrador sin ellas. Se amplía a medida que existan las
 * tablas: fotos (1.9), órdenes (1.13) y ventas (1.15). Las pantallas de /styleguide no lo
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

        $this->events($users['organizador@example.com'], $users['fotografo@example.com']);
    }

    /**
     * Un evento publicado con la portada de la demo, con el fotógrafo
     * verificado inscrito, y un borrador. Si no está la foto original (php
     * artisan demo:build) o el disco de medios no responde, el primero queda
     * en borrador: sin portada no se publica ni recibe fotógrafos.
     */
    private function events(User $organizer, User $photographer): void
    {
        $main = DemoCatalog::mainEvent();

        $published = $this->event($organizer, $main['slug'], [
            'name' => $main['name'],
            'sport_id' => Sport::query()->where('slug', 'running')->value('id'),
            'event_date' => $main['date'],
            'start_time' => '06:00',
            'city' => $main['city'],
            'venue' => 'Parque Los Fundadores',
            'cover_credit' => DemoCatalog::PHOTOGRAPHER,
        ]);

        if (! $published->hasCover()) {
            $this->demoCover($published, DemoCatalog::photos()[DemoCatalog::SECTIONS['cover']]['file']);
            $published->refresh();
        }

        $this->rules($published);

        if ($published->hasCover() && $published->isDraft()) {
            $published->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();
        }

        if (! $published->isDraft() && ! $published->enrollments()->where('user_id', $photographer->id)->exists()) {
            (new EventPhotographer)->forceFill([
                'event_id' => $published->id,
                'user_id' => $photographer->id,
                'status' => EnrollmentStatus::Approved,
                'guidelines_accepted_at' => now(),
                'decided_at' => now(),
            ])->save();
        }

        $this->event($organizer, 'clasica-ciclistica-del-llano-2026', [
            'name' => 'Clásica Ciclística del Llano',
            'sport_id' => Sport::query()->where('slug', 'ciclismo-de-ruta')->value('id'),
            'event_date' => '2026-11-22',
            'start_time' => '07:00',
            'city' => 'Villavicencio, Meta',
            'venue' => 'Vía a Puerto López',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(User $organizer, string $slug, array $attributes): Event
    {
        $event = Event::query()->firstOrNew(['slug' => $slug]);
        $event->fill($attributes);
        $event->organizer_id = $organizer->id;
        $event->save();

        return $event;
    }

    private function rules(Event $event): void
    {
        $rules = $event->rules()->firstOrNew();
        $rules->fill([
            'photo_price' => 12000,
            'package_price' => 45000,
            // Preventa desde la publicación hasta las 8 p. m. del día del evento.
            'presale_package_price' => 35000,
            'presale_ends_at' => $event->event_date->setTime(20, 0),
            'organizer_fee_bps' => 500,
            'enrollment_mode' => EnrollmentMode::Open,
            'max_photographers' => 8,
            'max_photos_per_photographer' => 1500,
            'upload_deadline' => $event->event_date->addDays(3)->endOfDay(),
            'bib_min' => 1,
            'bib_max' => 3000,
            'guidelines' => "Recoge el chaleco de prensa en la carpa de hidratación desde las 5:00 a. m. y úsalo durante toda la carrera.\nNo entres a la vía ni te atravieses a los corredores: ubícate en los puntos marcados del recorrido.\nSube solo fotos tomadas por ti.",
        ]);
        $rules->platform_fee_bps = PlatformSetting::current()->platform_fee_bps;
        $rules->save();
    }

    private function demoCover(Event $event, string $file): void
    {
        $source = public_path("demo/originales/{$file}");

        if (! File::exists($source)) {
            $this->command->warn("Sin portada de demo: falta {$source} (php artisan demo:build).");

            return;
        }

        try {
            $path = EventCover::uploadPath($event, (string) Str::uuid(), 'jpg');
            Media::disk()->put($path, File::get($source));
            $event->forceFill(['cover_status' => CoverStatus::Processing, 'cover_upload_path' => $path])->save();

            ProcessEventCover::dispatchSync($event, $path);
        } catch (Throwable $exception) {
            $this->command->warn("No pudimos subir la portada de demo ({$exception->getMessage()}). ¿Falta PHOTOSPEED_MEDIA_DISK=media_local?");
        }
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
