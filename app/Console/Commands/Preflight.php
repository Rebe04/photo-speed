<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

#[Signature('app:preflight {--connect : Además, prueba la base, Redis y los buckets de Spaces}')]
#[Description('Revisa que la configuración de producción esté completa antes de vender')]
class Preflight extends Command
{
    /**
     * Lo que se revisa en el servidor después de cada cambio del .env
     * (docs/deploy-forge.md, tarea 1.20). Un error impide vender bien; un
     * aviso es algo que se acepta mientras se prueba (las llaves de prueba
     * de Wompi antes de abrir). Termina con error si hay alguno.
     */
    public function handle(): int
    {
        $errors = 0;

        foreach ($this->checks() as $label => $problem) {
            $this->line($problem === null ? "  <fg=green>✔</> {$label}" : "  <fg=red>✘</> {$label}: {$problem}");
            $errors += $problem === null ? 0 : 1;
        }

        foreach ($this->warnings() as $warning) {
            $this->line("  <fg=yellow>!</> {$warning}");
        }

        if ($this->option('connect')) {
            foreach ($this->connections() as $label => $problem) {
                $this->line($problem === null ? "  <fg=green>✔</> {$label}" : "  <fg=red>✘</> {$label}: {$problem}");
                $errors += $problem === null ? 0 : 1;
            }
        }

        $this->newLine();

        if ($errors > 0) {
            $this->components->error("Hay {$errors} problemas por resolver.");

            return self::FAILURE;
        }

        $this->components->info('La configuración está completa.');

        return self::SUCCESS;
    }

    /**
     * Cada revisión, con el problema o null si está bien.
     *
     * @return array<string, string|null>
     */
    private function checks(): array
    {
        $wompi = (array) config('services.wompi');
        $legal = (array) config('photospeed.legal');

        return [
            'Ambiente de producción' => config('app.env') === 'production' ? null : 'APP_ENV no es production.',
            // Sin llave, cada página responde 500 aunque lo demás esté bien.
            'Llave de la aplicación' => blank(config('app.key')) ? 'APP_KEY está vacía: genérala con php artisan key:generate --show.' : null,
            'Textos en español' => config('app.locale') === 'es' ? null : 'APP_LOCALE no es es: la validación y los correos salen en otro idioma.',
            'Sin modo de depuración' => config('app.debug') ? 'APP_DEBUG está encendido: muestra errores con datos internos.' : null,
            'URL con HTTPS' => str_starts_with((string) config('app.url'), 'https://') ? null : 'APP_URL no empieza por https://.',
            'Colas, caché y sesiones en Redis' => $this->missing([
                'QUEUE_CONNECTION' => config('queue.default') === 'redis',
                'CACHE_STORE' => config('cache.default') === 'redis',
                'SESSION_DRIVER' => config('session.driver') === 'redis',
            ], 'no usa redis'),
            'Fotos en Spaces' => config('photospeed.media_disk') !== 'spaces'
                ? 'PHOTOSPEED_MEDIA_DISK no es spaces.'
                : $this->blank(['DO_SPACES_KEY' => config('filesystems.disks.spaces.key'), 'DO_SPACES_SECRET' => config('filesystems.disks.spaces.secret'), 'DO_SPACES_BUCKET' => config('filesystems.disks.spaces.bucket'), 'DO_SPACES_URL' => config('filesystems.disks.spaces.url')]),
            'Rekognition' => $this->blank(['AWS_ACCESS_KEY_ID' => config('services.rekognition.key'), 'AWS_SECRET_ACCESS_KEY' => config('services.rekognition.secret')]),
            'Pagos con Wompi' => config('photospeed.payment_gateway') !== 'wompi'
                ? 'PHOTOSPEED_PAYMENT_GATEWAY no es wompi.'
                : $this->blank([
                    'WOMPI_PUBLIC_KEY' => $wompi['public_key'] ?? null,
                    'WOMPI_PRIVATE_KEY' => $wompi['private_key'] ?? null,
                    'WOMPI_EVENTS_SECRET' => $wompi['events_secret'] ?? null,
                    'WOMPI_INTEGRITY_SECRET' => $wompi['integrity_secret'] ?? null,
                ]) ?? $this->wompiKeysMatch($wompi),
            'Correo' => in_array(config('mail.default'), ['log', 'array'], true)
                ? 'MAIL_MAILER no envía correos de verdad.'
                : (config('mail.from.address') === 'hello@example.com' ? 'MAIL_FROM_ADDRESS sigue con el del ejemplo.' : null),
            'Responsable de los datos' => $this->blank(collect($legal)->mapWithKeys(fn ($value, $key) => ['PHOTOSPEED_LEGAL_'.Str::upper((string) $key) => $value])->all()),
            'Correo de avisos' => filter_var(config('photospeed.alerts_email'), FILTER_VALIDATE_EMAIL) ? null : 'PHOTOSPEED_ALERTS_EMAIL no es un correo.',
            'Respaldos' => $this->blank(['BACKUP_SPACES_BUCKET' => config('filesystems.disks.backups.bucket'), 'BACKUP_ARCHIVE_PASSWORD' => config('backup.backup.password')]),
            // Sin las dos llaves, los formularios públicos no piden Turnstile (1.22).
            'Protección contra bots' => $this->blank(['TURNSTILE_SITE_KEY' => config('services.turnstile.site_key'), 'TURNSTILE_SECRET_KEY' => config('services.turnstile.secret_key')]),
        ];
    }

    /**
     * Lo que conviene revisar, sin impedir el despliegue.
     *
     * @return list<string>
     */
    private function warnings(): array
    {
        $warnings = [];

        if (str_starts_with((string) config('services.wompi.public_key'), 'pub_test_')) {
            $warnings[] = 'Wompi usa las llaves de prueba: nadie paga de verdad. Cámbialas por las de producción antes de abrir.';
        }

        if (config('logging.channels.stack.channels') === ['single']) {
            $warnings[] = 'El log es un solo archivo que crece sin límite: LOG_STACK=daily lo parte por días.';
        }

        // single y daily leen el mismo LOG_LEVEL.
        if (config('logging.channels.single.level') === 'debug') {
            $warnings[] = 'LOG_LEVEL=debug escribe de más en producción: usa info o warning.';
        }

        $warnings[] = 'Los límites de subida de PHP-FPM y nginx no se ven desde la consola: revísalos en Forge (docs/deploy-forge.md).';

        return $warnings;
    }

    /**
     * Prueba cada servicio de verdad: una consulta, un ping y un archivo que
     * se escribe y se borra en cada bucket.
     *
     * @return array<string, string|null>
     */
    private function connections(): array
    {
        return [
            'Conexión a la base' => $this->attempt(fn () => DB::select('select 1')),
            'Conexión a Redis' => $this->attempt(fn () => Redis::connection()->ping()),
            'Escritura en el bucket de fotos' => $this->attempt(fn () => $this->roundTrip('spaces')),
            'Escritura en el bucket de respaldos' => $this->attempt(fn () => $this->roundTrip('backups')),
        ];
    }

    private function roundTrip(string $disk): void
    {
        $path = 'preflight/'.Str::uuid().'.txt';
        Storage::disk($disk)->put($path, 'ok');
        Storage::disk($disk)->delete($path);
    }

    private function attempt(callable $check): ?string
    {
        try {
            $check();

            return null;
        } catch (Throwable $exception) {
            return Str::limit($exception->getMessage(), 200);
        }
    }

    /**
     * Las llaves de Wompi tienen que ser todas de prueba o todas de
     * producción: mezcladas, los pagos fallan al firmarse o al verificarse.
     *
     * @param  array<array-key, mixed>  $wompi
     */
    private function wompiKeysMatch(array $wompi): ?string
    {
        $test = str_starts_with((string) ($wompi['public_key'] ?? ''), 'pub_test_');
        $privateTest = str_starts_with((string) ($wompi['private_key'] ?? ''), 'prv_test_');

        return $test === $privateTest ? null : 'WOMPI_PUBLIC_KEY y WOMPI_PRIVATE_KEY son de ambientes distintos.';
    }

    /**
     * @param  array<string, mixed>  $values  variable => valor
     */
    private function blank(array $values): ?string
    {
        $empty = array_keys(array_filter($values, fn ($value): bool => blank($value)));

        return $empty === [] ? null : 'falta '.implode(', ', $empty).'.';
    }

    /**
     * @param  array<string, bool>  $checks  variable => si está bien
     */
    private function missing(array $checks, string $problem): ?string
    {
        $wrong = array_keys(array_filter($checks, fn (bool $ok): bool => ! $ok));

        return $wrong === [] ? null : implode(', ', $wrong)." {$problem}.";
    }
}
