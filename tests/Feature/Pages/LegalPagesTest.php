<?php

use App\Models\PlatformSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Páginas legales (§6, tarea 1.19): públicas, con los datos del sistema que
 * el texto cita.
 */

test('anyone can read the legal pages', function (string $route, string $component) {
    $this->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->where('version', config('photospeed.terms_version')));
})->with([
    'terms' => ['legal.terms', 'public/legal/terms'],
    'privacy' => ['legal.privacy', 'public/legal/privacy'],
    'photographers' => ['legal.photographers', 'public/legal/photographers'],
    'organizers' => ['legal.organizers', 'public/legal/organizers'],
]);

test('they live where the selfie notice and the checkout link to', function () {
    expect(route('legal.terms', absolute: false))->toBe('/terminos')
        ->and(route('legal.privacy', absolute: false))->toBe('/privacidad')
        ->and(route('legal.photographers', absolute: false))->toBe('/terminos/fotografos')
        ->and(route('legal.organizers', absolute: false))->toBe('/terminos/organizadores');
});

test('signed in users read them too', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('legal.privacy'))
        ->assertOk();
});

test('the text quotes the current fees, minimum prices and deadlines', function () {
    PlatformSetting::current()->update([
        'platform_fee_bps' => 1200,
        'max_organizer_fee_bps' => 600,
        'min_photo_fee' => 1500,
        'min_package_fee' => 4500,
    ]);
    config([
        'photospeed.face_data_retention_days' => 60,
        'photospeed.empty_package_days' => 20,
        'session.lifetime' => 120,
        'app.url' => 'https://fotos.example.com/',
    ]);

    $this->get(route('legal.organizers'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('appUrl', 'https://fotos.example.com')
            ->where('fees', [
                'platformBps' => 1200,
                'maxOrganizerBps' => 600,
                'minPhotoPrice' => 12500,
                'minPackagePrice' => 37500,
            ])
            ->where('faceDataRetentionDays', 60)
            ->where('emptyPackageDays', 20)
            ->where('sessionHours', 2));
});

test('the data controller shows only what is configured', function () {
    config(['photospeed.legal' => [
        'name' => 'Fotos Deportivas S.A.S.',
        'document' => 'NIT 900.123.456-8',
        'address' => '  ',
        'email' => 'datos@example.com',
        'phone' => null,
    ]]);

    $this->get(route('legal.privacy'))
        ->assertInertia(fn (Assert $page) => $page->where('operator', [
            'name' => 'Fotos Deportivas S.A.S.',
            'document' => 'NIT 900.123.456-8',
            'address' => null,
            'email' => 'datos@example.com',
            'phone' => null,
        ]));
});

test('the session length is rounded up to whole hours', function (int $minutes, int $hours) {
    config(['session.lifetime' => $minutes]);

    $this->get(route('legal.terms'))
        ->assertInertia(fn (Assert $page) => $page->where('sessionHours', $hours));
})->with([
    '30 minutes' => [30, 1],
    '90 minutes' => [90, 2],
    '2 hours' => [120, 2],
]);
