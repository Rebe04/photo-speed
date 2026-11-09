<?php

use Illuminate\Console\Scheduling\Schedule;
use Spatie\Backup\Config\Config;
use Spatie\Backup\Enums\Encryption;

/*
 * Respaldo diario de la base en Spaces (config/backup.php, tarea 1.20). El
 * respaldo de verdad se prueba en el servidor: necesita el pg_dump de la
 * misma versión de PostgreSQL.
 */

test('only the database is backed up, encrypted, to its own bucket', function () {
    $config = Config::fromArray(config('backup'));

    expect($config->backup->source->files->include)->toBe([])
        ->and($config->backup->source->databases)->toBe(['pgsql'])
        ->and($config->backup->encryption)->toBe(Encryption::Aes256)
        ->and($config->backup->destination->disks)->toBe(['backups'])
        ->and(config('filesystems.disks.backups.visibility'))->toBe('private')
        ->and(config('filesystems.disks.backups.bucket'))->not->toBe(config('filesystems.disks.spaces.bucket'));
});

test('the failures are mailed to the alerts address', function () {
    expect(config('backup.notifications.mail.to'))->toBeArray()
        ->and(array_values(config('backup.notifications.notifications')))->each->toBe(['mail']);
});

test('the backups are scheduled only in production', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event): bool => str_contains((string) $event->command, 'backup:'));

    expect($events)->toHaveCount(3)
        ->and($events->every(fn ($event): bool => $event->environments === ['production']))->toBeTrue()
        ->and($events->contains(fn ($event): bool => str_contains((string) $event->command, 'backup:run') && str_contains((string) $event->command, '--only-db')))->toBeTrue();
});
