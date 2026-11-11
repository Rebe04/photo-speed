<?php

use App\Enums\CoverStatus;
use App\Enums\HomeSection;
use App\Enums\Role;
use App\Jobs\ProcessHomeImage;
use App\Models\HomeImage;
use App\Models\User;
use App\Support\HomeImages;
use App\Support\Media;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Gestor de contenidos del inicio (1.24): el admin sube, recorta y describe
 * las fotos del hero, «Así de rápido» e «Instantes».
 */

beforeEach(function () {
    Storage::fake(Media::diskName());
    config()->set('photospeed.home_content', null);

    $this->admin = User::factory()->create()->assignRole(Role::Admin);
});

function homeJpeg(int $width, int $height): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#8E8C87'));
    $image->setImageFormat('jpeg');

    return $image->getImageBlob();
}

function homeOriginal(int $width = 3000, int $height = 2000): string
{
    $path = HomeImages::originalPath((string) Str::uuid(), 'jpg');
    Media::disk()->put($path, homeJpeg($width, $height));

    return $path;
}

/**
 * Una foto recién confirmada, lista para que el job la procese.
 */
function homeImageToProcess(HomeSection $section, int $width = 3000, int $height = 2000, array $attributes = []): HomeImage
{
    return HomeImage::factory()->processing()->create([
        'section' => $section,
        'original_path' => homeOriginal($width, $height),
        ...$attributes,
    ]);
}

function processHomeImage(HomeImage $image): HomeImage
{
    (new ProcessHomeImage($image, (string) $image->processing_token))->handle();

    return $image->fresh();
}

test('only admins reach the home content manager', function () {
    $organizer = User::factory()->create()->assignRole(Role::Organizer);
    $image = HomeImage::factory()->create();

    $this->actingAs($organizer)->get(route('admin.home-content.edit'))->assertForbidden();
    $this->actingAs($organizer)
        ->postJson(route('admin.home-content.upload-url'), ['content_type' => 'image/jpeg', 'size' => 1000])
        ->assertForbidden();
    $this->actingAs($organizer)
        ->post(route('admin.home-content.images.store'), ['section' => 'hero', 'path' => homeOriginal()])
        ->assertForbidden();
    $this->actingAs($organizer)
        ->patch(route('admin.home-content.images.update', $image), ['alt' => 'x', 'credit_author' => 'y'])
        ->assertForbidden();
    $this->actingAs($organizer)->delete(route('admin.home-content.images.destroy', $image))->assertForbidden();

    expect(HomeImage::query()->count())->toBe(1);
});

test('the admin gets a presigned URL for a photo of the home page', function () {
    $response = $this->actingAs($this->admin)
        ->postJson(route('admin.home-content.upload-url'), ['content_type' => 'image/webp', 'size' => 4_000_000])
        ->assertOk()
        ->assertJsonStructure(['path', 'url', 'headers']);

    expect(HomeImages::isOriginalPath($response->json('path')))->toBeTrue()
        ->and($response->json('path'))->toEndWith('.webp');
});

test('the presigned URL is refused for files that are not photos or weigh too much', function (array $payload, string $field) {
    $this->actingAs($this->admin)
        ->postJson(route('admin.home-content.upload-url'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'pdf' => [['content_type' => 'application/pdf', 'size' => 1000], 'content_type'],
    'too heavy' => [['content_type' => 'image/jpeg', 'size' => HomeImages::MAX_BYTES + 1], 'size'],
]);

test('confirming creates the photo, queues it and keeps the credit of the previous one', function () {
    Queue::fake();
    HomeImage::factory()->hero()->create(['credit_author' => 'Esteban Benítez', 'caption' => 'Festival de San Martín']);
    $path = homeOriginal();

    $this->actingAs($this->admin)
        ->post(route('admin.home-content.images.store'), ['section' => 'hero', 'path' => $path])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.home-content.edit'));

    $image = HomeImage::query()->latest('id')->firstOrFail();

    expect($image->section)->toBe(HomeSection::Hero)
        ->and($image->status)->toBe(CoverStatus::Processing)
        ->and($image->original_path)->toBe($path)
        ->and($image->path)->toBeNull()
        ->and($image->credit_author)->toBe('Esteban Benítez')
        ->and($image->caption)->toBe('Festival de San Martín')
        ->and($image->alt)->toBeNull();

    Queue::assertPushed(ProcessHomeImage::class, fn (ProcessHomeImage $job) => $job->image->is($image)
        && $job->token === $image->processing_token);
});

test('a path that is not an upload of the home page, or is already used, is refused', function (Closure $path) {
    Queue::fake();

    $this->actingAs($this->admin)
        ->post(route('admin.home-content.images.store'), ['section' => 'moment', 'path' => $path()])
        ->assertSessionHasErrors('path');

    Queue::assertNothingPushed();
})->with([
    'another folder' => [fn () => 'events/1/cover/uploads/2f1c7a1e-5b0d-4d4c-9a49-6a1f0f3b9e21.jpg'],
    'already used' => [fn () => HomeImage::factory()->create()->original_path],
]);

test('a missing upload is refused', function () {
    Queue::fake();

    $this->actingAs($this->admin)
        ->post(route('admin.home-content.images.store'), [
            'section' => 'hero',
            'path' => HomeImages::originalPath((string) Str::uuid(), 'jpg'),
        ])
        ->assertSessionHasErrors(['photo' => 'No encontramos la foto subida. Inténtalo de nuevo.']);

    expect(HomeImage::query()->count())->toBe(0);
});

test('moments take up to the limit and go to the end of the list', function () {
    Queue::fake();
    HomeImage::factory()->count(HomeImages::MAX_MOMENTS - 1)->sequence(fn ($sequence) => ['position' => $sequence->index])->create();

    $this->actingAs($this->admin)
        ->post(route('admin.home-content.images.store'), ['section' => 'moment', 'path' => homeOriginal()])
        ->assertSessionHasNoErrors();

    expect(HomeImage::query()->latest('id')->firstOrFail()->position)->toBe(HomeImages::MAX_MOMENTS - 1);

    $extra = homeOriginal();

    $this->actingAs($this->admin)
        ->post(route('admin.home-content.images.store'), ['section' => 'moment', 'path' => $extra])
        ->assertSessionHasErrors(['photo' => '«Instantes» puede tener hasta 12 fotos.']);

    expect(HomeImage::query()->count())->toBe(HomeImages::MAX_MOMENTS)
        ->and(Media::disk()->exists($extra))->toBeFalse();
});

test('a horizontal hero is cropped to 2:3 in the center and gets public versions', function () {
    $image = processHomeImage(homeImageToProcess(HomeSection::Hero, 3000, 2000));

    expect($image->status)->toBe(CoverStatus::Ready)
        ->and($image->processing_token)->toBeNull()
        ->and($image->original_width)->toBe(3000)
        ->and($image->original_height)->toBe(2000)
        ->and($image->width)->toBe(1333)
        ->and($image->height)->toBe(2000)
        ->and($image->crop[0])->toEqualWithDelta(0.2778, 0.001)
        ->and($image->crop[2])->toEqualWithDelta(0.4444, 0.001);

    $disk = Media::disk();

    foreach ([360, 540, 720, 1080] as $width) {
        expect($disk->exists(HomeImages::variantPath((string) $image->path, $width)))->toBeTrue();
    }

    expect($disk->exists(HomeImages::variantPath((string) $image->path, 1440)))->toBeFalse()
        ->and($disk->getVisibility(HomeImages::variantPath((string) $image->path, 1080)))->toBe('public')
        ->and($disk->exists($image->original_path))->toBeTrue();
});

test('the saved crop is applied and «Así de rápido» comes out square', function () {
    $image = processHomeImage(homeImageToProcess(HomeSection::How, 3000, 2000, ['crop' => [0.5, 0.25, 0.4, 0.6]]));

    expect($image->status)->toBe(CoverStatus::Ready)
        ->and($image->width)->toBe(1200)
        ->and($image->height)->toBe(1200);
});

test('moments keep their own proportion', function () {
    $image = processHomeImage(homeImageToProcess(HomeSection::Moment, 2000, 3000));

    expect($image->crop)->toBeNull()
        ->and($image->width)->toBe(2000)
        ->and($image->height)->toBe(3000);
});

test('a photo too small to crop, or not a photo, fails without touching the current one', function (int $width, int $height, bool $corrupt) {
    $current = HomeImage::factory()->hero()->create();
    $image = homeImageToProcess(HomeSection::Hero, $width, $height);

    if ($corrupt) {
        Media::disk()->put($image->original_path, 'no es una imagen');
    }

    $image = processHomeImage($image);

    expect($image->status)->toBe(CoverStatus::Failed)
        ->and($image->path)->toBeNull()
        ->and($current->fresh())->not->toBeNull();
})->with([
    'narrow original' => [1000, 1500, false],
    'crop under the minimum' => [1200, 800, false],
    'not an image' => [3000, 2000, true],
]);

test('a new hero replaces the previous one once it is ready', function () {
    $previous = HomeImage::factory()->hero()->create();
    Media::disk()->put($previous->original_path, 'original');
    Media::disk()->put(HomeImages::variantPath((string) $previous->path, 1080), 'webp');

    processHomeImage(homeImageToProcess(HomeSection::Hero));

    expect($previous->fresh())->toBeNull()
        ->and(Media::disk()->exists($previous->original_path))->toBeFalse()
        ->and(Media::disk()->exists(HomeImages::variantPath((string) $previous->path, 1080)))->toBeFalse()
        ->and(HomeImage::query()->where('section', HomeSection::Hero)->count())->toBe(1);
});

test('a job that was overtaken by a newer upload or crop changes nothing', function () {
    $image = homeImageToProcess(HomeSection::Hero);
    $staleToken = (string) $image->processing_token;
    $image->forceFill(['processing_token' => 'newer'])->save();

    (new ProcessHomeImage($image, $staleToken))->handle();

    expect($image->fresh()->path)->toBeNull()
        ->and(Media::disk()->allFiles(HomeImages::DIRECTORY))->toBe([$image->original_path]);
});

test('cropping again regenerates the versions and clears the bib box', function () {
    Queue::fake();
    $image = HomeImage::factory()->how()->create();

    $this->actingAs($this->admin)
        ->put(route('admin.home-content.images.crop', $image), ['crop' => [0, 0, 0.6667, 1]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.home-content.edit'));

    $image->refresh();

    expect($image->crop)->toBe([0, 0, 0.6667, 1])
        ->and($image->bib_box)->toBeNull()
        ->and($image->status)->toBe(CoverStatus::Processing)
        ->and($image->path)->not->toBeNull();

    Queue::assertPushed(ProcessHomeImage::class, fn (ProcessHomeImage $job) => $job->token === $image->processing_token);
});

test('a crop out of the photo, out of proportion or too small is refused', function (array $crop, string $message) {
    Queue::fake();
    $image = HomeImage::factory()->hero()->create();

    $this->actingAs($this->admin)
        ->put(route('admin.home-content.images.crop', $image), ['crop' => $crop])
        ->assertSessionHasErrors(['crop' => $message]);

    Queue::assertNothingPushed();
})->with([
    'outside' => [[0.6, 0, 0.4444, 1], 'El recorte tiene que quedar dentro de la foto.'],
    'square' => [[0, 0, 0.6667, 1], 'El recorte tiene que conservar la proporción de su sección.'],
    'too small' => [[0, 0, 0.15, 0.3375], 'El recorte es muy pequeño: tiene que medir al menos 720 px de ancho.'],
]);

test('moments cannot be cropped', function () {
    $image = HomeImage::factory()->create();

    $this->actingAs($this->admin)
        ->put(route('admin.home-content.images.crop', $image), ['crop' => [0, 0, 1, 1]])
        ->assertSessionHasErrors(['crop' => 'Esta foto no se puede recortar.']);
});

test('the details are saved with what each section needs', function () {
    $how = HomeImage::factory()->how()->create(['alt' => null, 'bib' => null, 'bib_box' => null]);

    $this->actingAs($this->admin)
        ->patch(route('admin.home-content.images.update', $how), ['alt' => '', 'credit_author' => 'Ana', 'bib' => '23A'])
        ->assertSessionHasErrors(['alt', 'bib']);

    $this->actingAs($this->admin)
        ->patch(route('admin.home-content.images.update', $how), [
            'alt' => ' Corredor con el pulgar arriba ',
            'credit_author' => 'Ana Gómez',
            'bib' => '2381',
            'bib_box' => ['0.37', '0.71', '0.25', '0.21'],
            'caption' => 'no aplica aquí',
        ])
        ->assertSessionHasNoErrors();

    $how->refresh();

    expect($how->alt)->toBe('Corredor con el pulgar arriba')
        ->and($how->credit_author)->toBe('Ana Gómez')
        ->and($how->bib)->toBe('2381')
        ->and($how->bib_box)->toBe([0.37, 0.71, 0.25, 0.21])
        ->and($how->caption)->toBeNull();

    $this->actingAs($this->admin)
        ->patch(route('admin.home-content.images.update', $how), [
            'alt' => 'Corredor', 'credit_author' => 'Ana Gómez', 'bib' => '2381', 'bib_box' => '',
        ])
        ->assertSessionHasNoErrors();

    expect($how->fresh()->bib_box)->toBeNull();
});

test('a photo of «Así de rápido» without a bib is shown as found with a selfie', function () {
    $how = HomeImage::factory()->how()->create(['bib' => '2381']);

    $this->actingAs($this->admin)
        ->patch(route('admin.home-content.images.update', $how), [
            'alt' => 'Patinadora sonriendo en la curva', 'credit_author' => 'Ana Gómez', 'bib' => '', 'bib_box' => [0.4, 0.2, 0.2, 0.25],
        ])
        ->assertSessionHasNoErrors();

    expect($how->fresh()->bib)->toBeNull()
        ->and($how->fresh()->isPublishable())->toBeTrue();

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('how.bib', null)
            ->where('how.bibBox', [0.4, 0.2, 0.2, 0.25])
            ->where('how.image.alt', 'Patinadora sonriendo en la curva'));
});

test('a bib box out of the photo is refused', function () {
    $how = HomeImage::factory()->how()->create();

    $this->actingAs($this->admin)
        ->patch(route('admin.home-content.images.update', $how), [
            'alt' => 'Corredor', 'credit_author' => 'Ana', 'bib' => '2381', 'bib_box' => [0.8, 0.8, 0.5, 0.5],
        ])
        ->assertSessionHasErrors(['bib_box' => 'El recuadro del dorsal tiene que quedar dentro de la foto.']);
});

test('moments move up and down and can be removed with their files', function () {
    [$first, $second, $third] = HomeImage::factory()->count(3)->sequence(fn ($sequence) => ['position' => $sequence->index])->create()->all();

    $this->actingAs($this->admin)
        ->post(route('admin.home-content.images.move', $third), ['direction' => 'up'])
        ->assertRedirect(route('admin.home-content.edit'));

    expect(HomeImage::query()->inSection(HomeSection::Moment)->pluck('id')->all())->toBe([$first->id, $third->id, $second->id]);

    $this->actingAs($this->admin)->post(route('admin.home-content.images.move', $first), ['direction' => 'up']);

    expect(HomeImage::query()->inSection(HomeSection::Moment)->pluck('id')->all())->toBe([$first->id, $third->id, $second->id]);

    Media::disk()->put($second->original_path, 'original');
    Media::disk()->put(HomeImages::variantPath((string) $second->path, 720), 'webp');

    $this->actingAs($this->admin)
        ->delete(route('admin.home-content.images.destroy', $second))
        ->assertRedirect(route('admin.home-content.edit'));

    expect($second->fresh())->toBeNull()
        ->and(Media::disk()->exists($second->original_path))->toBeFalse()
        ->and(Media::disk()->exists(HomeImages::variantPath((string) $second->path, 720)))->toBeFalse();
});

test('the manager shows the latest photo of each section and its crop data', function () {
    $previous = HomeImage::factory()->hero()->create();
    $latest = HomeImage::factory()->hero()->processing()->create();
    $moment = HomeImage::factory()->create(['sport' => 'Ciclismo']);

    $this->actingAs($this->admin)
        ->get(route('admin.home-content.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/home-content')
            ->where('hero.image.id', $latest->id)
            ->where('hero.image.status', 'processing')
            ->where('hero.showsPrevious', true)
            ->where('how.image', null)
            ->where('moments.0.id', $moment->id)
            ->where('moments.0.sport', 'Ciclismo')
            ->where('moments.0.aspect', null)
            ->where('moments.0.original.width', 3000)
            ->where('limits.maxMoments', HomeImages::MAX_MOMENTS));

    expect($previous->fresh())->not->toBeNull();
});

test('the home page shows the photos of the manager before the content file', function () {
    $path = tempnam(sys_get_temp_dir(), 'home').'.json';
    file_put_contents($path, json_encode(['moments' => [[
        'src' => '/media/file.webp', 'width' => 1080, 'height' => 1620, 'alt' => 'Del archivo', 'credit' => ['author' => 'Otro'],
    ]]]));
    config()->set('photospeed.home_content', $path);

    $hero = HomeImage::factory()->hero()->create();
    HomeImage::factory()->how()->create();
    HomeImage::factory()->create(['position' => 1, 'alt' => 'Segunda']);
    HomeImage::factory()->create(['position' => 0, 'alt' => 'Primera', 'sport' => 'Patinaje']);
    // Sin descripción o sin versiones, no sale.
    HomeImage::factory()->create(['position' => 2, 'alt' => null]);
    HomeImage::factory()->processing()->create(['position' => 3]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('hero.image.width', 1600)
            ->where('hero.image.credit.author', 'Esteban Benítez')
            ->where('hero.caption', 'Media Maratón del Meta · 4 de octubre')
            ->where('hero.exposure', 'f/3.5 · 1/320 s · ISO 500 · 85 mm')
            ->where('hero.focal', [0.5, 0.5])
            ->where('how.bib', '2381')
            ->where('how.bibBox', [0.37, 0.71, 0.25, 0.21])
            ->has('moments', 2)
            ->where('moments.0.alt', 'Primera')
            ->where('moments.0.sport', 'Patinaje')
            ->where('moments.1.alt', 'Segunda'));

    expect(HomeImages::picture($hero)['srcSet'])->toContain('-1440.webp 1440w');
});

test('without photos in the manager the home page keeps using the content file', function () {
    $path = tempnam(sys_get_temp_dir(), 'home').'.json';
    file_put_contents($path, json_encode(['moments' => [[
        'src' => '/media/file.webp', 'width' => 1080, 'height' => 1620, 'alt' => 'Del archivo', 'credit' => ['author' => 'Otro'],
    ]]]));
    config()->set('photospeed.home_content', $path);
    HomeImage::factory()->create(['alt' => null]);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('hero', null)
            ->has('moments', 1)
            ->where('moments.0.alt', 'Del archivo'));
});

test('uploads:prune removes originals of the home page that no photo uses', function () {
    $used = HomeImage::factory()->create();
    $disk = Media::disk();
    $orphan = HomeImages::originalPath((string) Str::uuid(), 'jpg');
    $recent = HomeImages::originalPath((string) Str::uuid(), 'jpg');

    $disk->put($used->original_path, 'a');
    $disk->put($orphan, 'b');
    touch($disk->path($used->original_path), now()->subDays(2)->getTimestamp());
    touch($disk->path($orphan), now()->subDays(2)->getTimestamp());
    $disk->put($recent, 'c');

    $this->artisan('uploads:prune')
        ->expectsOutputToContain('0 originales, 0 portadas y 1 fotos del inicio sin confirmar.')
        ->assertSuccessful();

    expect($disk->exists($used->original_path))->toBeTrue()
        ->and($disk->exists($orphan))->toBeFalse()
        ->and($disk->exists($recent))->toBeTrue();
});
