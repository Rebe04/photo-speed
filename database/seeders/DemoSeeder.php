<?php

namespace Database\Seeders;

use App\Actions\Sales\RecordSale;
use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\CouponDiscountType;
use App\Enums\CouponFunding;
use App\Enums\CoverStatus;
use App\Enums\DocumentType;
use App\Enums\EnrollmentMode;
use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Enums\LinkIcon;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\OrganizerProfileStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayoutMethod;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Enums\SponsorPaymentMethod;
use App\Enums\SurplusReason;
use App\Jobs\ProcessEventCover;
use App\Jobs\ProcessPhotoJob;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LinkPageLink;
use App\Models\Order;
use App\Models\Photo;
use App\Models\PlatformSetting;
use App\Models\SponsorPackage;
use App\Models\Sport;
use App\Models\User;
use App\Support\Demo\DemoCatalog;
use App\Support\EventCover;
use App\Support\EventPhoto;
use App\Support\Media;
use App\Support\Revenue;
use Illuminate\Database\Eloquent\Builder;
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
 * fotógrafo verificado inscrito, y un borrador sin ellas. El publicado
 * tiene fotos de la demo con dorsales confirmados, sugeridos y sin leer,
 * para la identificación de dorsales (1.11), y una compra pagada del atleta con
 * sus derechos y su reparto (1.15), que llena los paneles de ventas (1.17). Las pantallas de /styleguide no lo
 * necesitan: leen el manifiesto de public/demo (php artisan demo:build).
 */
class DemoSeeder extends Seeder
{
    /**
     * Fotos del evento publicado (DemoCatalog) y sus dorsales, como los
     * dejaría DetectBibsJob: número => [estado, confianza]. Un 1584 que en
     * realidad es el 1534, para corregir; sin dorsales, fotos sin lectura.
     *
     * @var array<string, array<int, array{BibDetectionStatus, int}>> las claves numéricas quedan como int
     */
    private const array PHOTOS = [
        'mmm-14' => ['2381' => [BibDetectionStatus::Suggested, 7420]],
        'mmm-04' => ['617' => [BibDetectionStatus::Confirmed, 9610], '575' => [BibDetectionStatus::Suggested, 6830]],
        'mmm-612-a' => ['612' => [BibDetectionStatus::Confirmed, 9870]],
        'mmm-612-f' => ['612' => [BibDetectionStatus::Suggested, 7150]],
        'mmm-1534-a' => ['1534' => [BibDetectionStatus::Confirmed, 9540]],
        'mmm-1534-c' => ['1584' => [BibDetectionStatus::Suggested, 6420]],
        'mmm-21k-a' => [],
        'mmm-01' => [],
    ];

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

        $this->events($users['organizador@example.com'], $users['fotografo@example.com'], $users['test@example.com']);
        $this->coupons($users['admin@example.com']);
        $this->organizerCoupons($users['organizador@example.com']);
        $this->sponsored($users['admin@example.com']);
        $this->linkPage();
    }

    /**
     * Los enlaces de ejemplo de la página de enlaces (/enlaces, tarea 1.31),
     * debajo de los dos eventos más recientes.
     */
    private function linkPage(): void
    {
        if (LinkPageLink::query()->exists()) {
            return;
        }

        PlatformSetting::current()->update(['link_page_tagline' => 'Encuentra tus fotos del evento']);

        foreach ([
            ['Síguenos en Instagram', 'https://instagram.com/photospeed', LinkIcon::Instagram],
            ['Escríbenos por WhatsApp', 'https://wa.me/573001234567', LinkIcon::Whatsapp],
            ['Inscríbete como fotógrafo', 'https://photospeed.test/register?como=fotografo', LinkIcon::Camera],
        ] as $position => [$title, $url, $icon]) {
            LinkPageLink::query()->create(['title' => $title, 'url' => $url, 'icon' => $icon, 'is_active' => true])
                ->forceFill(['position' => $position])
                ->save();
        }
    }

    /**
     * Un evento patrocinado (§3.6, 1.28): la clásica en borrador, con un
     * paquete de fotos que el organizador ya pagó. Se ve en Admin →
     * Patrocinados (solo el superadmin).
     */
    private function sponsored(User $admin): void
    {
        $event = Event::query()->where('slug', 'clasica-ciclistica-del-llano-2026')->first();

        if ($event === null || ! $event->isDraft()) {
            return;
        }

        $event->forceFill(['sponsored' => true])->save();

        if (! $event->sponsorPackages()->exists()) {
            $package = new SponsorPackage([
                'photos' => 2000,
                'amount' => 1_800_000,
                'method' => SponsorPaymentMethod::Transfer,
                'reference' => 'DEMO-001',
            ]);
            $package->event_id = $event->id;
            $package->approved_at = now();
            $package->created_by = $admin->id;
            $package->save();
        }
    }

    /**
     * Los cupones del organizador en su evento publicado (§3.5, 1.27b): el
     * suyo, de su comisión, y el compartido del evento, con los fotógrafos.
     */
    private function organizerCoupons(User $organizer): void
    {
        $event = Event::query()->where('slug', DemoCatalog::mainEvent()['slug'])->first();

        if ($event === null || $event->isDraft()) {
            return;
        }

        $coupons = [
            'CLUB5' => ['funding' => CouponFunding::Organizer, 'percent_bps' => 500, 'campaign' => 'Inscritos'],
            'JUNTOS10' => ['funding' => CouponFunding::EventShared, 'percent_bps' => 1000, 'campaign' => 'Inscritos'],
        ];

        foreach ($coupons as $code => $attributes) {
            Coupon::query()->firstOrCreate(['code' => $code], [
                'discount_type' => CouponDiscountType::Percent,
                'event_id' => $event->id,
                'max_uses_per_buyer' => 1,
                'created_by' => $organizer->id,
                ...$attributes,
            ]);
        }
    }

    /**
     * Cupones para probar el resumen de pago (§3.5, 1.27): uno de cada
     * tipo. Admin → Cupones lo ve solo el superadmin (PHOTOSPEED_SUPER_ADMINS).
     */
    private function coupons(User $admin): void
    {
        $coupons = [
            'DEMO10' => ['funding' => CouponFunding::Platform, 'percent_bps' => 1000, 'campaign' => 'Demo'],
            'COMPARTIDO5' => ['funding' => CouponFunding::Shared, 'percent_bps' => 500, 'campaign' => 'Demo'],
            'GRATIS' => ['funding' => CouponFunding::Platform, 'percent_bps' => 10_000, 'max_uses' => 5, 'campaign' => 'Demo'],
        ];

        foreach ($coupons as $code => $attributes) {
            Coupon::query()->firstOrCreate(['code' => $code], [
                'discount_type' => CouponDiscountType::Percent,
                'max_uses_per_buyer' => 1,
                'created_by' => $admin->id,
                ...$attributes,
            ]);
        }
    }

    /**
     * Un evento publicado con la portada de la demo, con el fotógrafo
     * verificado inscrito y una compra del atleta, y un borrador. Si no está
     * la foto original (php artisan demo:build) o el disco de medios no
     * responde, el primero queda en borrador: sin portada no se publica ni
     * recibe fotógrafos.
     */
    private function events(User $organizer, User $photographer, User $buyer): void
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
                'shared_discount_bps' => 1000,
                'shared_discount_accepted_at' => now(),
                'decided_at' => now(),
            ])->save();
        }

        if (! $published->isDraft()) {
            $this->photos($published, $photographer);
            $this->sale($published, $buyer);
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
            // Preventa: abre con la primera foto y cierra con la subida (1.15c).
            'presale_package_price' => 35000,
            'organizer_fee_bps' => 500,
            // El compartido del evento (1.27b), aceptado por el fotógrafo de la demo.
            'max_shared_discount_bps' => 1000,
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

    /**
     * Sube las fotos de la demo como el fotógrafo y las procesa de verdad
     * (thumb, vistas previas con marca de agua, versión para OCR), pero sin
     * llamar a Rekognition: los dorsales salen de PHOTOS.
     */
    private function photos(Event $event, User $photographer): void
    {
        $catalog = DemoCatalog::photos();
        // ProcessPhotoJob encola DetectBibsJob, que llamaría a Rekognition:
        // mientras tanto, lo encolado se descarta.
        $queue = config('queue.default');
        config(['queue.connections.demo-discard' => ['driver' => 'null'], 'queue.default' => 'demo-discard']);

        try {
            foreach (self::PHOTOS as $id => $bibs) {
                $name = $catalog[$id]['file'];
                $photo = $event->photos()->where('original_name', $name)->first() ?? $this->uploadPhoto($event, $photographer, $name);

                // Ya identificada en una pasada anterior, o la foto de demo no está.
                if ($photo?->status !== PhotoStatus::Processed) {
                    continue;
                }

                foreach ($bibs as $number => [$status, $confidence]) {
                    $photo->bibDetections()->forceCreate([
                        'bib_number' => (string) $number,
                        'confidence' => $confidence,
                        'bbox' => $id === DemoCatalog::SECTIONS['how'] ? DemoCatalog::howBibBoxInPhoto() : null,
                        'source' => BibDetectionSource::Ocr,
                        'status' => $status,
                    ]);
                }

                $photo->forceFill(['status' => PhotoStatus::Ready])->save();
            }
        } catch (Throwable $exception) {
            $this->command->warn("No pudimos subir las fotos de demo ({$exception->getMessage()}). ¿Falta PHOTOSPEED_MEDIA_DISK=media_local?");
        } finally {
            config(['queue.default' => $queue]);
        }

        // Como ConfirmPhotoUpload: los duplicados y los archivos ilegibles no ocupan cupo.
        $event->enrollments()->where('user_id', $photographer->id)->update(['photos_count' => $event->photos()
            ->where('photographer_id', $photographer->id)
            ->whereNotIn('status', [PhotoStatus::Duplicate, PhotoStatus::Failed])
            ->count()]);

        // Como DetectBibsJob: con la primera foto lista, el evento vende (§4.1).
        if ($event->status === EventStatus::Published && $event->photos()->where('status', PhotoStatus::Ready)->exists()) {
            $event->forceFill(['status' => EventStatus::Selling])->save();
        }
    }

    /**
     * Una compra pagada del atleta, con la pasarela de prueba: las fotos
     * sueltas del 1534 y del 617, y los paquetes del 612 y del 1534, con sus
     * derechos y su reparto (1.15). Los paquetes se reparten al registrarse
     * si la subida ya cerró. Así los paneles de ventas tienen datos (1.17):
     * la foto del 1534 se vende dos veces, suelta y en su paquete. Lleva el
     * pago que la pagó y uno repetido, de otra pestaña, por devolver en
     * Devoluciones (1.18b).
     */
    private function sale(Event $event, User $buyer): void
    {
        $photo = fn (string $bib): ?Photo => $event->photos()
            ->where('status', PhotoStatus::Ready)
            ->whereHas('bibDetections', fn (Builder $detections) => $detections->where('bib_number', $bib)->where('status', BibDetectionStatus::Confirmed))
            ->first();
        $photos = array_filter([$photo('1534'), $photo('617')]);

        $existing = Order::query()->whereBelongsTo($event)->where('buyer_id', $buyer->id)->first();

        if ($existing !== null) {
            // Una base sembrada antes de la 1.18b tiene la orden sin sus pagos.
            $this->payments($existing);

            return;
        }

        if ($photos === []) {
            return;
        }

        $items = [
            ...array_map(fn (Photo $photo): array => ['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => $event->rules->photo_price], array_values($photos)),
            ['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => $event->rules->package_price],
            ['type' => OrderItemType::Package, 'bib_number' => '1534', 'price' => $event->rules->package_price],
        ];
        $subtotal = array_sum(array_column($items, 'price'));

        $order = (new Order)->forceFill([
            'buyer_id' => $buyer->id,
            'buyer_email' => $buyer->email,
            'event_id' => $event->id,
            'status' => OrderStatus::Paid,
            'subtotal' => $subtotal,
            'gateway' => 'fake',
            'gateway_reference' => 'demo-'.Str::uuid(),
            'gateway_fee' => Revenue::gatewayFee($subtotal),
            'paid_at' => now(),
        ]);
        $order->save();
        $order->items()->createMany($items);

        $this->payments($order);

        app(RecordSale::class)->handle($order);
    }

    /**
     * El pago que pagó la orden de demo y uno repetido, de otra pestaña, que
     * queda por devolver (1.18b). Solo si la orden todavía no tiene pagos.
     */
    private function payments(Order $order): void
    {
        if ($order->status !== OrderStatus::Paid || $order->payments()->exists()) {
            return;
        }

        foreach ([$order->gateway_reference, 'demo-'.Str::uuid()] as $index => $transaction) {
            $payment = $order->payments()->create([
                'gateway' => 'fake',
                'reference' => $order->id.'-'.Str::lower((string) Str::ulid()),
                'transaction_id' => $transaction,
                'status' => PaymentStatus::Approved,
                'amount' => $order->subtotal,
                'charged_cents' => $order->subtotal * 100,
                'charged_currency' => 'COP',
                'method' => $index === 0 ? 'NEQUI' : 'PSE',
                'expires_at' => now()->addMinutes(30),
            ]);

            if ($index === 1) {
                $payment->forceFill(['surplus_reason' => SurplusReason::Duplicate, 'refund_due_at' => now()])->save();
            }
        }
    }

    /**
     * Sube una foto de la demo como el fotógrafo y la procesa. Null si falta
     * el original (php artisan demo:build).
     */
    private function uploadPhoto(Event $event, User $photographer, string $file): ?Photo
    {
        $source = public_path("demo/originales/{$file}");

        if (! File::exists($source)) {
            return null;
        }

        $path = EventPhoto::originalPath($event->id, $photographer->id, (string) Str::uuid());
        Media::disk()->put($path, File::get($source), ['visibility' => 'private']);

        $photo = (new Photo)->forceFill([
            'event_id' => $event->id,
            'photographer_id' => $photographer->id,
            'original_path' => $path,
            'original_name' => $file,
            'size_bytes' => File::size($source),
        ]);
        $photo->save();

        ProcessPhotoJob::dispatchSync($photo);

        return $photo->refresh();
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

        // Los dos enviaron su postulación: el que falta verificar está en la cola del admin (1.3b).
        $user->photographerProfile()->whereNull('submitted_at')->update(['submitted_at' => now()]);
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
