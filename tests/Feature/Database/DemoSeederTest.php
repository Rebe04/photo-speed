<?php

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\OrganizerProfileStatus;
use App\Enums\PayoutMethod;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Jobs\ProcessPhotoJob;
use App\Models\Entitlement;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrganizerProfile;
use App\Models\PayoutAccount;
use App\Models\PhotographerProfile;
use App\Models\User;
use App\Support\Media;
use App\Support\PhotoSales;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

// La portada de demo nunca sale a Spaces desde los tests.
beforeEach(fn () => Storage::fake(Media::diskName()));

test('the demo seeder refuses to run outside the local environment', function () {
    $this->seed(DemoSeeder::class);
})->throws(LogicException::class, 'DemoSeeder solo corre en local.');

test('the database seeder creates no demo data outside the local environment', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(0);
});

test('the demo seeder creates one account per role in local', function () {
    app()['env'] = 'local';
    // Las fotos de la demo no hacen falta aquí, y procesarlas tarda.
    Bus::fake([ProcessPhotoJob::class]);

    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(User::count())->toBe(6)
        ->and(User::firstWhere('email', 'fotografo@example.com')->hasRole(Role::Photographer))->toBeTrue()
        ->and(User::firstWhere('email', 'organizador@example.com')->hasRole(Role::Organizer))->toBeTrue()
        ->and(User::firstWhere('email', 'admin@example.com')->hasRole(Role::Admin))->toBeTrue()
        ->and(User::firstWhere('email', 'test@example.com')->getRoleNames()->all())->toBe([Role::Athlete->value]);
});

test('the demo seeder leaves profiles ready and two of them waiting for the admin', function () {
    app()['env'] = 'local';
    // Las fotos de la demo no hacen falta aquí, y procesarlas tarda.
    Bus::fake([ProcessPhotoJob::class]);

    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    $photographer = User::firstWhere('email', 'fotografo@example.com');
    $organizer = User::firstWhere('email', 'organizador@example.com');

    expect($photographer->photographerProfile->isVerified())->toBeTrue()
        ->and($photographer->payoutAccount->method)->toBe(PayoutMethod::Nequi)
        ->and($organizer->organizerProfile->isApproved())->toBeTrue()
        ->and($organizer->payoutAccount->method)->toBe(PayoutMethod::BankTransfer)
        ->and(PhotographerProfile::whereNull('verified_at')->count())->toBe(1)
        ->and(OrganizerProfile::where('status', OrganizerProfileStatus::Pending)->count())->toBe(1)
        ->and(PayoutAccount::count())->toBe(3);
});

test('the demo seeder gives the organizer a draft without rules and an event published only with its cover', function () {
    app()['env'] = 'local';
    // Las fotos de la demo no hacen falta aquí, y procesarlas tarda.
    Bus::fake([ProcessPhotoJob::class]);

    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    $events = User::firstWhere('email', 'organizador@example.com')->events()->get()->keyBy('slug');
    $main = $events->get('media-maraton-del-meta-2026');

    expect($events)->toHaveCount(2)
        ->and($events->get('clasica-ciclistica-del-llano-2026')->status)->toBe(EventStatus::Draft)
        ->and($events->get('clasica-ciclistica-del-llano-2026')->rules)->toBeNull()
        ->and($main->rules->package_price)->toBe(45000)
        ->and($main->rules->guidelines)->toContain('chaleco')
        ->and($main->startsAt()->format('H:i'))->toBe('06:00')
        ->and($main->rules->presale_package_price)->toBe(35000)
        ->and($main->presaleEndsAt()->format('Y-m-d H:i'))->toBe($main->event_date->format('Y-m-d').' 20:00')
        ->and($main->cover_credit)->toBe('Esteban Benítez')
        // Sin la foto original de la demo no hay portada, y sin portada no se publica.
        ->and($main->isDraft())->toBe(! $main->hasCover())
        // Publicado, el fotógrafo verificado queda inscrito (una sola vez).
        ->and($main->enrollments()->count())->toBe($main->hasCover() ? 1 : 0);
});

test('the published demo event has photos to identify bibs when the demo photos exist', function () {
    app()['env'] = 'local';

    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    $main = Event::firstWhere('slug', 'media-maraton-del-meta-2026');

    if (! File::exists(public_path('demo/originales/mmm-14.jpg'))) {
        expect($main->photos()->count())->toBe(0);

        return;
    }

    expect($main->photos()->count())->toBeGreaterThan(0)
        ->and($main->status)->toBe(EventStatus::Selling)
        ->and($main->photos()->where('status', '!=', PhotoStatus::Ready)->count())->toBe(0)
        ->and($main->photos()->pendingBibReview()->count())->toBeGreaterThan(0)
        ->and($main->photos()->unidentified()->count())->toBeLessThan($main->photos()->count())
        ->and($main->enrollments()->sole()->photos_count)->toBe($main->photos()->count());

    // La compra del atleta, una sola vez aunque se siembre de nuevo.
    $order = Order::query()->sole();

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->buyer->email)->toBe('test@example.com')
        ->and(Entitlement::query()->count())->toBe(4)
        ->and((int) LedgerEntry::query()->sum('amount') + $order->gateway_fee)->toBe($order->subtotal)
        // Los paneles de ventas tienen datos: las dos fotos sueltas y, con la
        // subida de la demo ya cerrada, las de los paquetes (1.17).
        ->and(PhotoSales::query()->count())->toBeGreaterThan(2);
});
