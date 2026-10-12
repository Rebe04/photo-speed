<?php

use App\Actions\Purchases\DownloadPhoto;
use App\Models\Photo;
use App\Support\Media;
use Illuminate\Support\Facades\Storage;

/*
 * El disco local de desarrollo (`media_local`) ignora las opciones de las
 * URLs temporales: la descarga de Mis compras (1.16) pasa por una ruta que
 * aplica `Content-Disposition: attachment`, como Spaces.
 *
 * Los tests usan el disco local (phpunit.xml). La ruta y las URLs se
 * configuran al arrancar con ese disco, así que los archivos van a su
 * carpeta real y cada test borra el suyo.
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
    expect(Media::isLocal())->toBeTrue();

    withLocalOriginal(function (Photo $photo) {
        $this->get(app(DownloadPhoto::class)->handle($photo))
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
