<?php

use App\Enums\EventStatus;
use App\Jobs\SendLoginLinkJob;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceConsent;
use App\Models\FaceDetection;
use App\Models\Photo;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeRekognition;

/*
 * Protección contra bots con Cloudflare Turnstile (tarea 1.22) en el
 * registro, la búsqueda por selfie, «borrar mis datos» y «entrar con correo».
 * El token se revisa antes de llamar a Rekognition o de enviar el correo.
 */

beforeEach(function () {
    config([
        'services.turnstile.site_key' => '1x00000000000000000000AA',
        'services.turnstile.secret_key' => '1x0000000000000000000000000000000AA',
    ]);

    Queue::fake([SendLoginLinkJob::class]);
    $this->rekognition = FakeRekognition::bind();

    // Un evento con una cara: si el formulario pasa, Rekognition la busca.
    $this->event = Event::factory()->published()->create(['status' => EventStatus::Selling]);
    $enrollment = EventPhotographer::factory()->create(['event_id' => $this->event->id]);
    FaceDetection::factory()->for(Photo::factory()->uploadedBy($enrollment)->ready()->create())->create();
});

function turnstileSays(array $body, int $status = 200): void
{
    Http::fake([Turnstile::VERIFY_URL => Http::response($body, $status)]);
}

/**
 * La URL de cada formulario y lo que manda, sin el token.
 *
 * @return array{0: string, 1: array<string, mixed>}
 */
function turnstileForm(string $form, Event $event): array
{
    $selfie = UploadedFile::fake()->image('selfie.jpg', 800, 1000);

    return match ($form) {
        'register' => [route('register.store'), [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'account_type' => 'athlete',
            'terms' => '1',
        ]],
        'selfie search' => [route('events.selfie.store', $event), ['selfie' => $selfie]],
        'face data erasure' => [route('face-data-erasure.store'), ['selfie' => $selfie]],
        'login link' => [route('login-link.store'), ['email' => 'ana@example.com']],
    };
}

/**
 * Si el formulario hizo su trabajo: crear la cuenta, buscar o borrar con
 * Rekognition, o encolar el correo.
 */
function turnstileFormWent(string $form, FakeRekognition $rekognition): bool
{
    return match ($form) {
        'register' => User::query()->where('email', 'ana@example.com')->exists(),
        'selfie search', 'face data erasure' => FaceConsent::query()->exists() && $rekognition->commands !== [],
        'login link' => Queue::pushed(SendLoginLinkJob::class)->isNotEmpty(),
    };
}

$forms = ['register', 'selfie search', 'face data erasure', 'login link'];

test('a missing token is refused before doing anything', function (string $form) {
    Http::fake();
    [$url, $data] = turnstileForm($form, $this->event);

    $this->post($url, $data)
        ->assertSessionHasErrors([Turnstile::FIELD => 'Confirma que no eres un robot e inténtalo de nuevo.']);

    expect(turnstileFormWent($form, $this->rekognition))->toBeFalse()
        ->and($this->rekognition->commands)->toBe([])
        ->and(FaceConsent::query()->count())->toBe(0);

    Http::assertNothingSent();
})->with($forms);

test('a token Cloudflare rejects is refused before doing anything', function (string $form) {
    turnstileSays(['success' => false, 'error-codes' => ['invalid-input-response']]);
    [$url, $data] = turnstileForm($form, $this->event);

    $this->post($url, [...$data, Turnstile::FIELD => 'bad-token'])
        ->assertSessionHasErrors([Turnstile::FIELD => 'Confirma que no eres un robot e inténtalo de nuevo.']);

    expect(turnstileFormWent($form, $this->rekognition))->toBeFalse()
        ->and($this->rekognition->commands)->toBe([])
        ->and(FaceConsent::query()->count())->toBe(0);
})->with($forms);

test('a refused token leaves its reason in the log, never the token', function () {
    Log::spy();
    turnstileSays(['success' => false, 'error-codes' => ['timeout-or-duplicate']]);
    [$url, $data] = turnstileForm('selfie search', $this->event);

    $this->post($url, $data)->assertSessionHasErrors(Turnstile::FIELD);
    $this->post($url, [...$data, Turnstile::FIELD => 'used-token'])->assertSessionHasErrors(Turnstile::FIELD);

    Log::shouldHaveReceived('info')->with('Turnstile: the form came without a valid token.', ['field' => Turnstile::FIELD])->once();
    Log::shouldHaveReceived('info')->with('Turnstile rejected the token.', ['codes' => ['timeout-or-duplicate']])->once();
});

test('a valid token goes through, checked with the secret and the visitor IP', function (string $form) {
    turnstileSays(['success' => true]);
    $this->rekognition->finds();
    [$url, $data] = turnstileForm($form, $this->event);

    $this->post($url, [...$data, Turnstile::FIELD => 'good-token'])
        ->assertSessionHasNoErrors();

    expect(turnstileFormWent($form, $this->rekognition))->toBeTrue();

    Http::assertSent(fn (ClientRequest $request) => $request->url() === Turnstile::VERIFY_URL
        && $request['secret'] === '1x0000000000000000000000000000000AA'
        && $request['response'] === 'good-token'
        && $request['remoteip'] === '127.0.0.1');
})->with($forms);

test('without the keys the forms do not ask for it', function (string $form, array $keys) {
    config($keys);
    Http::fake();
    $this->rekognition->finds();
    [$url, $data] = turnstileForm($form, $this->event);

    $this->post($url, $data)->assertSessionHasNoErrors();

    expect(turnstileFormWent($form, $this->rekognition))->toBeTrue();

    Http::assertNothingSent();
})->with($forms)->with([
    'no secret' => [['services.turnstile.secret_key' => null]],
    'no site key' => [['services.turnstile.site_key' => '']],
]);

test('a used, overlong or odd token is refused', function (array $body, int $status, string $token) {
    turnstileSays($body, $status);
    [$url, $data] = turnstileForm('login link', $this->event);

    $this->post($url, [...$data, Turnstile::FIELD => $token])->assertSessionHasErrors(Turnstile::FIELD);

    Queue::assertNotPushed(SendLoginLinkJob::class);
})->with([
    'used' => [['success' => false, 'error-codes' => ['timeout-or-duplicate']], 200, 'used-token'],
    'overlong' => [['success' => true], 200, str_repeat('x', 2049)],
    'a 4xx without the usual body' => [[], 400, 'weird-token'],
]);

test('if Cloudflare is down the form goes through and it is logged', function (Closure $cloudflare) {
    Log::spy();
    $cloudflare();
    [$url, $data] = turnstileForm('login link', $this->event);

    $this->post($url, [...$data, Turnstile::FIELD => 'token'])->assertSessionHasNoErrors();

    Queue::assertPushed(SendLoginLinkJob::class);
    Log::shouldHaveReceived('warning')->once();
})->with([
    'no answer' => [fn () => Http::fake([Turnstile::VERIFY_URL => Http::failedConnection()])],
    'server error' => [fn () => turnstileSays([], 503)],
    'not json' => [fn () => Http::fake([Turnstile::VERIFY_URL => Http::response('<html>oops</html>')])],
]);

test('Cloudflare errors that are not about the token let the form through', function (string $code, string $level) {
    Log::spy();
    turnstileSays(['success' => false, 'error-codes' => [$code]]);
    [$url, $data] = turnstileForm('login link', $this->event);

    $this->post($url, [...$data, Turnstile::FIELD => 'token'])->assertSessionHasNoErrors();

    Queue::assertPushed(SendLoginLinkJob::class);
    Log::shouldHaveReceived($level)->once();
})->with([
    'internal error' => ['internal-error', 'warning'],
    'wrong secret' => ['invalid-input-secret', 'error'],
]);

test('the pages get the site key only when both keys are set', function () {
    $this->get(route('login-link.create'))
        ->assertInertia(fn (Assert $page) => $page->where('turnstileSiteKey', '1x00000000000000000000AA'));

    config(['services.turnstile.secret_key' => null]);

    $this->get(route('login-link.create'))
        ->assertInertia(fn (Assert $page) => $page->where('turnstileSiteKey', null));
});
