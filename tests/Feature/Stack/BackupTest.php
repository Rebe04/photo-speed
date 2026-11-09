<?php

use Illuminate\Console\Scheduling\Schedule;
use Spatie\Backup\Config\Config;
use Spatie\Backup\Enums\Encryption;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;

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

test('the failures are mailed to the alerts address and the successes are not', function () {
    expect(config('backup.notifications.mail.to'))->toBeArray()
        ->and(config('backup.notifications.notifications'))->toBe([
            BackupHasFailedNotification::class => ['mail'],
            UnhealthyBackupWasFoundNotification::class => ['mail'],
            CleanupHasFailedNotification::class => ['mail'],
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class => [],
        ]);
});

test('every notification of the package has its channels, or sending it breaks the backup', function () {
    // BaseNotification::via() lee la clave de cada clase sin valor por
    // defecto: una que falte rompe `backup:run` después de subir el zip.
    $classes = collect(glob(base_path('vendor/spatie/laravel-backup/src/Notifications/Notifications/*.php')))
        ->map(fn (string $path): string => 'Spatie\\Backup\\Notifications\\Notifications\\'.basename($path, '.php'));

    expect($classes)->not->toBeEmpty()
        ->and(array_keys(Config::fromArray(config('backup'))->notifications->notifications))
        ->toEqualCanonicalizing($classes->all());
});

test('the backups are scheduled only in production', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event): bool => str_contains((string) $event->command, 'backup:'));

    expect($events)->toHaveCount(3)
        ->and($events->every(fn ($event): bool => $event->environments === ['production']))->toBeTrue()
        ->and($events->contains(fn ($event): bool => str_contains((string) $event->command, 'backup:run') && str_contains((string) $event->command, '--only-db')))->toBeTrue();
});
