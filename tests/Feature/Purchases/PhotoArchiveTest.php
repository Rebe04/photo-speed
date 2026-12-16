<?php

use App\Actions\Sales\RecordSale;
use App\Enums\DownloadSource;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PhotoArchiveStatus;
use App\Jobs\BuildPhotoArchiveJob;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Photo;
use App\Models\PhotoArchive;
use App\Models\PhotoDownload;
use App\Models\PhotoDownloadEvent;
use App\Models\User;
use App\Notifications\PhotoArchiveReady;
use App\Support\Media;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * «Descargar todas» en Mis compras (§4.3, tarea 2.11): el ZIP con todas las
 * fotos compradas en el evento, armado en la cola, y su descarga, que cuenta
 * como descargar cada foto (retracto, 1.19c).
 */

beforeEach(function () {
    Notification::fake();
    Queue::fake([BuildPhotoArchiveJob::class]);
    Storage::fake(Media::diskName());
    // El disco falso no firma URLs: esta deja ver el archivo y cómo se descarga.
    Storage::disk(Media::diskName())->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiresAt, array $options): string => "https://media.test/{$path}?".http_build_query($options),
    );

    $this->event = Event::factory()->published()->create();
    $this->photographer = EventPhotographer::factory()->for($this->event)->create();
    $this->buyer = User::factory()->withoutPassword()->create();
});

/**
 * Una foto lista del evento con su original en el disco, con el dorsal
 * confirmado si se da.
 */
function archivePhoto(EventPhotographer $enrollment, ?string $bib = null): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
    Media::disk()->put($photo->original_path, "jpeg-{$photo->id}");

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);
    }

    return $photo;
}

/**
 * Una orden pagada del comprador con esas fotos sueltas o paquetes de dorsal.
 *
 * @param  list<Photo|string>  $items
 */
function archiveOrder(User $buyer, Event $event, array $items): Order
{
    $order = Order::factory()->for($event)->paid()->create(['buyer_id' => $buyer->id, 'buyer_email' => $buyer->email]);

    $order->items()->createMany(array_map(fn (Photo|string $item): array => $item instanceof Photo
        ? ['type' => OrderItemType::Photo, 'photo_id' => $item->id, 'price' => 12000]
        : ['type' => OrderItemType::Package, 'bib_number' => $item, 'price' => 40000], $items));

    app(RecordSale::class)->handle($order);

    return $order;
}

/**
 * Pide el ZIP como el botón y corre el job que quedó en la cola.
 */
function requestArchive(User $buyer, Event $event): PhotoArchive
{
    test()->actingAs($buyer)->post(route('purchases.archive.store', $event->slug))->assertRedirect();

    $job = Queue::pushed(BuildPhotoArchiveJob::class)->last();
    $job->handle();

    return PhotoArchive::query()->latest('id')->firstOrFail();
}

/**
 * Las entradas del ZIP: nombre => [contenido, método de compresión].
 *
 * @return array<string, array{0: string, 1: int}>
 */
function zipEntries(PhotoArchive $archive): array
{
    $file = tempnam(sys_get_temp_dir(), 'zip-test-');
    file_put_contents($file, Media::disk()->get((string) $archive->path));

    $zip = new ZipArchive;
    expect($zip->open($file))->toBeTrue();
    $entries = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $entries[$stat['name']] = [$zip->getFromIndex($i), $stat['comp_method']];
    }

    $zip->close();
    unlink($file);

    return $entries;
}

test('the zip carries every purchased photo of the event, uncompressed, with its download name', function () {
    $single = archivePhoto($this->photographer);
    $bibPhotos = [archivePhoto($this->photographer, '612'), archivePhoto($this->photographer, '612')];
    $notMine = archivePhoto($this->photographer, '700');
    archiveOrder($this->buyer, $this->event, [$single]);
    archiveOrder($this->buyer, $this->event, ['612']);

    $archive = requestArchive($this->buyer, $this->event);

    $slug = $this->event->slug;
    $expected = collect([$single, ...$bibPhotos])->mapWithKeys(fn (Photo $photo) => ["{$slug}-{$photo->id}.jpg" => ["jpeg-{$photo->id}", ZipArchive::CM_STORE]])->all();

    expect($archive->status)->toBe(PhotoArchiveStatus::Ready)
        ->and($archive->size_bytes)->toBeGreaterThan(0)
        ->and($archive->expires_at->diffInHours(now()->addDay()))->toBeLessThan(1)
        ->and(zipEntries($archive))->toEqualCanonicalizing($expected)
        ->and(zipEntries($archive))->not->toHaveKey("{$slug}-{$notMine->id}.jpg");
});

test('the zip is built in its own queue and connection', function () {
    archiveOrder($this->buyer, $this->event, [archivePhoto($this->photographer), archivePhoto($this->photographer)]);

    $this->actingAs($this->buyer)->post(route('purchases.archive.store', $this->event->slug))->assertRedirect();

    Queue::assertPushed(BuildPhotoArchiveJob::class, fn (BuildPhotoArchiveJob $job): bool => $job->connection === 'redis-zips' && $job->queue === 'zips');
    expect(config('queue.connections.redis-zips.retry_after'))->toBeGreaterThan((new BuildPhotoArchiveJob(PhotoArchive::query()->sole()))->timeout);
});

test('the buyer gets an email with a link to my purchases when the zip is ready', function () {
    archiveOrder($this->buyer, $this->event, [archivePhoto($this->photographer), archivePhoto($this->photographer)]);

    requestArchive($this->buyer, $this->event);

    Notification::assertSentTo($this->buyer, PhotoArchiveReady::class, function (PhotoArchiveReady $notice) {
        $mail = $notice->toMail($this->buyer);

        expect($mail->subject)->toBe("Tus fotos de {$this->event->name} están listas en un ZIP")
            ->and($mail->introLines[0])->toBe("Pusimos en un solo ZIP las 2 fotos que compraste en {$this->event->name}.")
            ->and($mail->introLines[1])->toContain('24 horas');

        $this->post($mail->actionUrl)->assertRedirect(route('purchases.show', $this->event->slug));

        return true;
    });
});

test('asking again for the same photos gives the same zip', function () {
    archiveOrder($this->buyer, $this->event, [archivePhoto($this->photographer), archivePhoto($this->photographer)]);

    $this->actingAs($this->buyer)->post(route('purchases.archive.store', $this->event->slug));
    $this->actingAs($this->buyer)->post(route('purchases.archive.store', $this->event->slug));

    Queue::assertPushed(BuildPhotoArchiveJob::class, 1);
    expect(PhotoArchive::query()->count())->toBe(1);
});

test('new photos for the package make a new zip', function () {
    archiveOrder($this->buyer, $this->event, ['612']);
    archivePhoto($this->photographer, '612');
    archivePhoto($this->photographer, '612');
    $first = requestArchive($this->buyer, $this->event);

    archivePhoto($this->photographer, '612');
    $second = requestArchive($this->buyer, $this->event);

    expect($second->id)->not->toBe($first->id)
        ->and($second->photo_ids)->toHaveCount(3);
});

test('a zip that failed can be asked for again', function () {
    archiveOrder($this->buyer, $this->event, [archivePhoto($this->photographer), archivePhoto($this->photographer)]);
    $this->actingAs($this->buyer)->post(route('purchases.archive.store', $this->event->slug));
    $job = Queue::pushed(BuildPhotoArchiveJob::class)->sole();

    $job->failed(new RuntimeException('Spaces is down'));

    expect(PhotoArchive::query()->sole()->status)->toBe(PhotoArchiveStatus::Failed);

    $this->actingAs($this->buyer)->post(route('purchases.archive.store', $this->event->slug));

    Queue::assertPushed(BuildPhotoArchiveJob::class, 2);
});

test('the download counts as downloading every photo, in every order that covers it', function () {
    $single = archivePhoto($this->photographer, '612');
    $other = archivePhoto($this->photographer, '612');
    $photoOrder = archiveOrder($this->buyer, $this->event, [$single]);
    $packageOrder = archiveOrder($this->buyer, $this->event, ['612']);
    $archive = requestArchive($this->buyer, $this->event);

    $url = $this->actingAs($this->buyer)
        ->get(route('purchases.archive.download', $archive))
        ->assertRedirect()
        ->headers->get('Location');

    expect($url)->toStartWith("https://media.test/archives/{$archive->id}.zip?")
        ->and(urldecode($url))->toContain("ResponseContentDisposition=attachment; filename=\"{$this->event->slug}-fotos.zip\"")
        ->and(PhotoDownload::query()->where('order_id', $photoOrder->id)->pluck('photo_id')->all())->toBe([$single->id])
        ->and(PhotoDownload::query()->where('order_id', $packageOrder->id)->pluck('photo_id')->sort()->values()->all())->toBe([$single->id, $other->id]);
});

test('each photo of the downloaded zip is recorded with the time and the device, without the ip', function () {
    $first = archivePhoto($this->photographer);
    $second = archivePhoto($this->photographer);
    $order = archiveOrder($this->buyer, $this->event, [$first, $second]);
    $archive = requestArchive($this->buyer, $this->event);

    $this->actingAs($this->buyer)
        ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0.0.0 Mobile Safari/537.36')
        ->get(route('purchases.archive.download', $archive))
        ->assertRedirect();

    $events = PhotoDownloadEvent::query()->orderBy('photo_id')->get();

    expect($events)->toHaveCount(2)
        ->and($events->pluck('photo_id')->all())->toBe([$first->id, $second->id])
        ->and($events->pluck('order_id')->unique()->all())->toBe([$order->id])
        ->and($events->first()->source)->toBe(DownloadSource::Archive)
        ->and($events->first()->only(['device', 'os', 'browser', 'app']))->toBe(['device' => 'phone', 'os' => 'android', 'browser' => 'samsung', 'app' => null]);
});

test('the zip of another account does not exist', function () {
    archiveOrder($this->buyer, $this->event, [archivePhoto($this->photographer), archivePhoto($this->photographer)]);
    $archive = requestArchive($this->buyer, $this->event);

    $this->actingAs(User::factory()->create())->get(route('purchases.archive.download', $archive))->assertNotFound();

    expect(PhotoDownload::query()->count())->toBe(0);
});

test('an expired zip is no longer delivered', function () {
    archiveOrder($this->buyer, $this->event, [archivePhoto($this->photographer), archivePhoto($this->photographer)]);
    $archive = requestArchive($this->buyer, $this->event);

    $this->travel(25)->hours();

    $this->actingAs($this->buyer)->get(route('purchases.archive.download', $archive))->assertNotFound();
});

test('a zip with photos of an order undone after it was built is not delivered', function () {
    $kept = archivePhoto($this->photographer);
    $undone = archivePhoto($this->photographer);
    archiveOrder($this->buyer, $this->event, [$kept]);
    $order = archiveOrder($this->buyer, $this->event, [$undone]);
    $archive = requestArchive($this->buyer, $this->event);

    $order->forceFill(['status' => OrderStatus::Refunded])->save();

    $this->actingAs($this->buyer)->get(route('purchases.archive.download', $archive))->assertNotFound();
    expect(PhotoDownload::query()->count())->toBe(0);
});

test('my purchases offers the zip from two photos and follows it', function () {
    $first = archivePhoto($this->photographer);
    archiveOrder($this->buyer, $this->event, [$first]);

    $this->actingAs($this->buyer)->get(route('purchases.show', $this->event->slug))
        ->assertInertia(fn (Assert $page) => $page->where('archive', null));

    archiveOrder($this->buyer, $this->event, [archivePhoto($this->photographer)]);

    $this->actingAs($this->buyer)->get(route('purchases.show', $this->event->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->where('archive.photoCount', 2)
            ->where('archive.status', null)
            ->where('archive.downloadUrl', null)
            ->where('archive.requestUrl', route('purchases.archive.store', $this->event->slug)));

    $this->actingAs($this->buyer)->post(route('purchases.archive.store', $this->event->slug));

    $this->actingAs($this->buyer)->get(route('purchases.show', $this->event->slug))
        ->assertInertia(fn (Assert $page) => $page->where('archive.status', 'pending'));

    Queue::pushed(BuildPhotoArchiveJob::class)->sole()->handle();
    $archive = PhotoArchive::query()->sole();

    $this->actingAs($this->buyer)->get(route('purchases.show', $this->event->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->where('archive.status', 'ready')
            ->where('archive.sizeBytes', $archive->size_bytes)
            ->where('archive.downloadUrl', route('purchases.archive.download', $archive)));
});

test('without purchases in the event there is no zip to ask for', function () {
    $this->actingAs($this->buyer)->post(route('purchases.archive.store', $this->event->slug))->assertNotFound();

    Queue::assertNothingPushed();
});

test('the zip needs a signed in account', function () {
    $this->post(route('purchases.archive.store', $this->event->slug))->assertRedirect(route('login'));
});

test('expired zips are deleted from the table and from spaces', function () {
    archiveOrder($this->buyer, $this->event, [archivePhoto($this->photographer), archivePhoto($this->photographer)]);
    $archive = requestArchive($this->buyer, $this->event);

    Artisan::call('model:prune', ['--model' => [PhotoArchive::class]]);
    expect(PhotoArchive::query()->count())->toBe(1);

    $this->travel(25)->hours();
    Artisan::call('model:prune', ['--model' => [PhotoArchive::class]]);

    expect(PhotoArchive::query()->count())->toBe(0);
    Storage::disk(Media::diskName())->assertMissing((string) $archive->path);
});
