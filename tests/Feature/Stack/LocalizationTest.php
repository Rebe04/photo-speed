<?php

test('the application uses spanish and the bogota timezone', function () {
    expect(app()->getLocale())->toBe('es')
        ->and(config('app.timezone'))->toBe('America/Bogota')
        ->and(now()->getTimezone()->getName())->toBe('America/Bogota');
});

test('validation errors are returned in spanish', function () {
    $response = $this->post(route('register.store'), []);

    $response->assertSessionHasErrors([
        'name' => 'El campo nombre es obligatorio.',
        'email' => 'El campo correo electrónico es obligatorio.',
        'password' => 'El campo contraseña es obligatorio.',
    ]);
});

test('the email verification notification is translated', function () {
    expect(__('Verify Email Address'))->toBe('Verificar correo electrónico')
        ->and(trans('auth.failed'))->toBe('Estas credenciales no coinciden con nuestros registros.');
});
