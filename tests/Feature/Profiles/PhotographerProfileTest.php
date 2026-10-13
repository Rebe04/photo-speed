<?php

use App\Enums\DocumentType;
use App\Enums\Role;
use App\Models\PhotographerProfile;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function photographer(): User
{
    return User::factory()->create()->assignRole(Role::Athlete, Role::Photographer);
}

/**
 * @return array<string, string>
 */
function photographerForm(array $overrides = []): array
{
    return [
        'display_name' => 'Ana Foto',
        'bio' => 'Running y trail en Antioquia.',
        'instagram' => '@ana.foto',
        'city' => 'Medellín',
        'phone' => '300 123 4567',
        'document_type' => 'cc',
        'document_number' => '1.020.304.050',
        ...$overrides,
    ];
}

test('a photographer sees an empty profile form', function () {
    $user = photographer();

    $this->actingAs($user)
        ->get(route('photographer-profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/photographer-profile')
            ->where('profile', null)
            ->where('identity.locked', false)
            ->where('hasPayoutAccount', false),
        );
});

test('only photographers edit the photographer profile; the others see how to ask for the role', function () {
    $athlete = User::factory()->create()->assignRole(Role::Athlete);

    $this->actingAs($athlete)
        ->get(route('photographer-profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/become-photographer'));
    $this->actingAs($athlete)->patch(route('photographer-profile.update'), photographerForm())->assertForbidden();
});

test('a photographer creates the profile and their identity is normalized', function () {
    $user = photographer();

    $this->actingAs($user)
        ->patch(route('photographer-profile.update'), photographerForm())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('photographer-profile.edit'));

    $user->refresh();

    expect($user->photographerProfile)
        ->display_name->toBe('Ana Foto')
        ->instagram->toBe('ana.foto')
        ->city->toBe('Medellín')
        ->verified_at->toBeNull()
        ->and($user->phone)->toBe('3001234567')
        ->and($user->document_type)->toBe(DocumentType::CitizenshipCard)
        ->and($user->document_number)->toBe('1020304050');
});

test('saving again updates the same profile', function () {
    $user = photographer();

    $this->actingAs($user)->patch(route('photographer-profile.update'), photographerForm());
    $this->actingAs($user)->patch(route('photographer-profile.update'), photographerForm(['city' => 'Cali']));

    expect(PhotographerProfile::where('user_id', $user->id)->count())->toBe(1)
        ->and($user->fresh()->photographerProfile->city)->toBe('Cali');
});

test('an instagram profile link is reduced to the username', function () {
    $user = photographer();

    $this->actingAs($user)->patch(route('photographer-profile.update'), photographerForm([
        'instagram' => 'https://www.instagram.com/ana.foto/',
    ]));

    expect($user->fresh()->photographerProfile->instagram)->toBe('ana.foto');
});

test('the photographer profile is validated in spanish', function (array $overrides, string $field, string $message) {
    $this->actingAs(photographer())
        ->patch(route('photographer-profile.update'), photographerForm($overrides))
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'missing name' => [['display_name' => ''], 'display_name', 'El campo nombre público es obligatorio.'],
    'landline phone' => [['phone' => '6044441234'], 'phone', 'Escribe un celular colombiano de 10 dígitos, por ejemplo 300 123 4567.'],
    'letters in a CC' => [['document_number' => '10203A'], 'document_number', 'Escribe el número sin puntos ni espacios. La CC, la CE y el PPT llevan solo dígitos.'],
    'unknown document type' => [['document_type' => 'ti'], 'document_type', 'El valor seleccionado en tipo de documento no es válido.'],
]);

test('a passport accepts letters', function () {
    $user = photographer();

    $this->actingAs($user)
        ->patch(route('photographer-profile.update'), photographerForm(['document_type' => 'passport', 'document_number' => 'ab123456']))
        ->assertSessionHasNoErrors();

    expect($user->fresh()->document_number)->toBe('AB123456');
});

test('a verified photographer cannot change their document', function () {
    $profile = PhotographerProfile::factory()->verified()->create();
    $user = $profile->user->assignRole(Role::Photographer);
    $document = $user->document_number;

    $this->actingAs($user)
        ->patch(route('photographer-profile.update'), photographerForm(['document_number' => '99999999', 'phone' => '3109998877']))
        ->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->document_number)->toBe($document)
        ->and($user->phone)->toBe('3109998877')
        ->and($user->photographerProfile->isVerified())->toBeTrue();
});

test('phone and document are never shared with every page', function () {
    $user = User::factory()->withIdentity()->create()->assignRole(Role::Photographer);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('auth.user.phone')
            ->missing('auth.user.document_number'),
        );
});
