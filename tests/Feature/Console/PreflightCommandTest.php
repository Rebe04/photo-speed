<?php

/**
 * La configuración completa de producción, con llaves de mentira.
 */
function productionConfig(): void
{
    config([
        'app.env' => 'production',
        'app.locale' => 'es',
        'app.debug' => false,
        'app.url' => 'https://fotos.example.com',
        'queue.default' => 'redis',
        'cache.default' => 'redis',
        'session.driver' => 'redis',
        'photospeed.media_disk' => 'spaces',
        'filesystems.disks.spaces.key' => 'key',
        'filesystems.disks.spaces.secret' => 'secret',
        'filesystems.disks.spaces.bucket' => 'fotos',
        'filesystems.disks.spaces.url' => 'https://fotos.nyc3.cdn.digitaloceanspaces.com',
        'services.rekognition.key' => 'AKIA',
        'services.rekognition.secret' => 'secret',
        'photospeed.payment_gateway' => 'wompi',
        'services.wompi' => [
            'public_key' => 'pub_prod_x',
            'private_key' => 'prv_prod_x',
            'events_secret' => 'prod_events_x',
            'integrity_secret' => 'prod_integrity_x',
        ],
        'mail.default' => 'ses',
        'mail.from.address' => 'hola@fotos.example.com',
        'photospeed.legal' => [
            'name' => 'Ana Pérez',
            'document' => 'CC 123',
            'address' => 'Calle 1 # 2-3, Medellín',
            'email' => 'datos@fotos.example.com',
            'phone' => '3000000000',
        ],
        'photospeed.alerts_email' => 'alertas@fotos.example.com',
        'filesystems.disks.backups.bucket' => 'respaldos',
        'backup.backup.password' => 'secreto',
        'logging.channels.stack.channels' => ['daily'],
        'logging.channels.single.level' => 'info',
        'services.turnstile.site_key' => '0x4AAAAAAAsite',
        'services.turnstile.secret_key' => '0x4AAAAAAAsecret',
    ]);
}

test('a complete production configuration passes', function () {
    productionConfig();

    $this->artisan('app:preflight')
        ->expectsOutputToContain('La configuración está completa.')
        ->doesntExpectOutputToContain('✘')
        ->assertSuccessful();
});

test('each missing piece fails with what to fix', function (array $config, string $problem) {
    productionConfig();
    config($config);

    $this->artisan('app:preflight')
        ->expectsOutputToContain($problem)
        ->expectsOutputToContain('Hay 1 problemas por resolver.')
        ->assertFailed();
})->with([
    'app key' => [['app.key' => ''], 'APP_KEY está vacía'],
    'locale' => [['app.locale' => 'en'], 'APP_LOCALE no es es'],
    'debug' => [['app.debug' => true], 'APP_DEBUG está encendido'],
    'http' => [['app.url' => 'http://fotos.example.com'], 'APP_URL no empieza por https://'],
    'sync queue' => [['queue.default' => 'sync'], 'QUEUE_CONNECTION no usa redis'],
    'local media' => [['photospeed.media_disk' => 'media_local'], 'PHOTOSPEED_MEDIA_DISK no es spaces'],
    'fake gateway' => [['photospeed.payment_gateway' => 'fake'], 'PHOTOSPEED_PAYMENT_GATEWAY no es wompi'],
    'wompi secret' => [['services.wompi.integrity_secret' => ''], 'falta WOMPI_INTEGRITY_SECRET'],
    'mixed wompi keys' => [['services.wompi.private_key' => 'prv_test_x'], 'son de ambientes distintos'],
    'log mailer' => [['mail.default' => 'log'], 'MAIL_MAILER no envía correos'],
    'legal' => [['photospeed.legal.phone' => null], 'falta PHOTOSPEED_LEGAL_PHONE'],
    'alerts' => [['photospeed.alerts_email' => null], 'PHOTOSPEED_ALERTS_EMAIL no es un correo'],
    'backup password' => [['backup.backup.password' => null], 'falta BACKUP_ARCHIVE_PASSWORD'],
    'rekognition' => [['services.rekognition.secret' => null], 'falta AWS_SECRET_ACCESS_KEY'],
    'turnstile site key' => [['services.turnstile.site_key' => null], 'Protección contra bots: falta TURNSTILE_SITE_KEY'],
    'turnstile secret key' => [['services.turnstile.secret_key' => ''], 'Protección contra bots: falta TURNSTILE_SECRET_KEY'],
]);

test('the sandbox keys of Wompi are a warning, not an error', function () {
    productionConfig();
    config(['services.wompi.public_key' => 'pub_test_x', 'services.wompi.private_key' => 'prv_test_x']);

    $this->artisan('app:preflight')
        ->expectsOutputToContain('Wompi usa las llaves de prueba')
        ->assertSuccessful();
});
