<?php

use App\Actions\Purchases\DownloadPhoto;
use App\Actions\Sales\RecordSale;
use App\Enums\OrderItemType;
use App\Models\Order;
use App\Models\Photo;
use App\Support\Media;
use Illuminate\Support\Facades\Storage;

/*
 * El disco local de desarrollo (`media_local`) ignora las opciones de las
 * URLs temporales: la descarga de Mis compras (1.16) pasa por una ruta que
 * aplica `Content-Disposition: attachment`, como Spaces.
 *
 * Los tests usan el disco local (phpunit.xml), en su propia carpeta
 * (`storage/framework/testing/media`). La ruta y las URLs se configuran al
 * arrancar con ese disco, así que el disco no se reemplaza con
 * Storage::fake(): cada test borra su archivo.
 */

/**
 * Corre la prueba con el original de una foto lista en el disco local.
 */
function withLocalOriginal(Closure $test): void
{
    $photo = Photo::factory()->ready()->create();
    Storage::disk('media_local')->put($photo->original_path, 'jpeg');

    try {
        $test($photo);
    } finally {
        Storage::disk('media_local')->delete($photo->original_path);
    }
}

test('a local download comes as an attachment', function () {
    expect(Media::isLocal())->toBeTrue()
        ->and(config('filesystems.disks.media_local.root'))->toBe(storage_path('framework/testing/media'));

    withLocalOriginal(function (Photo $photo) {
        $order = Order::factory()->for($photo->event)->paid()->create(['subtotal' => 12000]);
        $order->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 12000]);
        app(RecordSale::class)->handle($order);

        $this->get(app(DownloadPhoto::class)->handle($photo, $order->buyer_id))
            ->assertOk()
            ->assertHeader('Content-Disposition', "attachment; filename=\"{$photo->event->slug}-{$photo->id}.jpg\"")
            ->assertStreamedContent('jpeg');
    });
});

test('the local download needs its signature', function () {
    withLocalOriginal(function (Photo $photo) {
        $this->get(route('media.download', ['path' => $photo->original_path, 'disposition' => 'attachment']))
            ->assertForbidden();
    });
});

test('other temporary urls of the local disk still show the file', function () {
    withLocalOriginal(function (Photo $photo) {
        $response = $this->get(Storage::disk('media_local')->temporaryUrl($photo->original_path, now()->addMinute()))->assertOk();

        expect($response->headers->get('Content-Disposition'))->toStartWith('inline');
    });
});
