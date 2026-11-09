<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;
use Spatie\DbDumper\Compressors\GzipCompressor;

/*
|--------------------------------------------------------------------------
| Respaldos de la base (spatie/laravel-backup, tarea 1.20)
|--------------------------------------------------------------------------
|
| Solo la base: el código está en GitHub y las fotos en Spaces. Cada noche
| `backup:run --only-db` saca un pg_dump comprimido, lo guarda en un zip
| cifrado (la base tiene datos personales de los compradores) y lo sube al
| disco `backups`, un bucket privado de Spaces. `backup:clean` borra los
| viejos y `backup:monitor` avisa si el último tiene más de un día. Los
| fallos llegan al correo de avisos (`photospeed.alerts_email`). Se programan
| en routes/console.php, solo en producción. Cómo restaurar uno:
| docs/deploy-forge.md, «Respaldos».
|
*/

return [

    'backup' => [
        'name' => 'photo-speed',

        'source' => [
            'files' => [
                'include' => [],
                'exclude' => [],
                'follow_links' => false,
                'ignore_unreadable_directories' => false,
                'relative_path' => null,
            ],

            'databases' => [
                'pgsql',
            ],
        ],

        'database_dump_compressor' => GzipCompressor::class,

        'database_dump_file_timestamp_format' => null,

        'database_dump_filename_base' => 'database',

        'database_dump_file_extension' => '',

        'destination' => [
            // El dump ya va comprimido con gzip: el zip solo lo guarda.
            'compression_method' => ZipArchive::CM_STORE,

            'compression_level' => 0,

            'filename_prefix' => '',

            'disks' => [
                'backups',
            ],

            'continue_on_failure' => false,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        // Sin ella no se puede abrir el respaldo: se guarda también fuera
        // del servidor (docs/deploy-forge.md).
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),

        'encryption' => 'aes256',

        'verify_backup' => true,

        'tries' => 2,

        'retry_delay' => 60,
    ],

    /*
     * Solo los fallos: un respaldo que salió bien no manda correo. Las de
     * éxito van sin canales, pero tienen que estar: el paquete busca la clave
     * de cada notificación y, si falta, el respaldo falla al terminar.
     */
    'notifications' => [
        'notifications' => [
            BackupHasFailedNotification::class => ['mail'],
            UnhealthyBackupWasFoundNotification::class => ['mail'],
            CleanupHasFailedNotification::class => ['mail'],
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class => [],
        ],

        'notifiable' => Notifiable::class,

        'mail' => [
            // Vacío en local; en producción lo exige app:preflight.
            'to' => array_filter([env('PHOTOSPEED_ALERTS_EMAIL')]),

            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
                'name' => env('MAIL_FROM_NAME', 'Example'),
            ],
        ],

        'slack' => [
            'webhook_url' => '',
            'channel' => null,
            'username' => null,
            'icon' => null,
        ],

        'discord' => [
            'webhook_url' => '',
            'username' => '',
            'avatar_url' => '',
        ],

        'webhook' => [
            'url' => '',
        ],
    ],

    'log_channel' => null,

    'monitor_backups' => [
        [
            'name' => 'photo-speed',
            'disks' => ['backups'],
            'health_checks' => [
                MaximumAgeInDays::class => 1,
                MaximumStorageInMegabytes::class => 5000,
            ],
        ],
    ],

    /*
     * Se guardan los de las últimas 2 semanas, uno por semana de los 2 meses
     * anteriores y uno por mes de los 6 anteriores. Un dato borrado (una
     * cuenta, un pago) sigue en los respaldos hasta que vencen.
     */
    'cleanup' => [
        'strategy' => DefaultStrategy::class,

        'default_strategy' => [
            'keep_all_backups_for_days' => 14,

            'keep_daily_backups_for_days' => 0,

            'keep_weekly_backups_for_weeks' => 8,

            'keep_monthly_backups_for_months' => 6,

            'keep_yearly_backups_for_years' => 0,

            'delete_oldest_backups_when_using_more_megabytes_than' => 5000,
        ],

        'tries' => 1,

        'retry_delay' => 0,
    ],

];
