<?php

namespace App\Providers;

use App\Payments\FakeGateway;
use App\Payments\PaymentGateway;
use App\Payments\WompiGateway;
use App\Support\Media;
use Aws\Rekognition\RekognitionClient;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Rekognition only reads from AWS S3 or raw bytes (max 5 MB), so images stored
        // on Spaces must be resized with Intervention and sent as bytes.
        $this->app->singleton(RekognitionClient::class, function (): RekognitionClient {
            $config = config('services.rekognition');

            $options = [
                'version' => 'latest',
                'region' => $config['region'],
            ];

            if (filled($config['key']) && filled($config['secret'])) {
                $options['credentials'] = [
                    'key' => $config['key'],
                    'secret' => $config['secret'],
                ];
            }

            return new RekognitionClient($options);
        });

        // La pasarela de pagos (§9, 1.14). La de prueba aprueba cualquier pago:
        // en producción no arranca.
        $this->app->bind(PaymentGateway::class, fn (): PaymentGateway => match (config('photospeed.payment_gateway')) {
            'wompi' => new WompiGateway(config('services.wompi')),
            'fake' => $this->app->isProduction()
                ? throw new RuntimeException('The fake payment gateway cannot run in production.')
                : new FakeGateway,
            default => throw new RuntimeException('Unknown payment gateway.'),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureLocalMedia();
    }

    /**
     * El disco local de desarrollo ignora las opciones de las URLs
     * temporales. Una descarga (`ResponseContentDisposition`, como la de
     * Mis compras, 1.16) pasa por una ruta que la aplica, como Spaces.
     */
    protected function configureLocalMedia(): void
    {
        if (! Media::isLocal()) {
            return;
        }

        $disk = Media::diskName();

        Storage::disk($disk)->buildTemporaryUrlsUsing(function (string $path, DateTimeInterface $expiration, array $options) use ($disk): string {
            if (isset($options['ResponseContentDisposition'])) {
                return URL::temporarySignedRoute('media.download', $expiration, [
                    'path' => $path,
                    'disposition' => $options['ResponseContentDisposition'],
                ]);
            }

            // La de Laravel: su ruta revisa la firma relativa.
            return URL::to(URL::temporarySignedRoute("storage.{$disk}", $expiration, ['path' => $path], absolute: false));
        });
    }

    /**
     * Los topes por IP son para un festival (1.22): cientos de corredores
     * salen por la misma IP del wifi del evento o de su operador móvil, y
     * Turnstile ya frena a los bots. Detrás de Cloudflare la IP es la del
     * visitante (bootstrap/app.php).
     */
    protected function configureRateLimiting(): void
    {
        // Subida de fotos (1.7): cada límite con su propio contador por
        // fotógrafo. Un `throttle:N,M` sin nombre cuenta en un solo contador
        // por usuario para todas las rutas, y las confirmaciones (una por
        // foto) agotaban el de las URLs: la subida se frenaba cada ~60 fotos.
        // Con estos, el tope es la conexión: 720 URLs y 600 fotos por minuto.
        RateLimiter::for('photo-upload-urls', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('user:'.$request->user()?->id));
        RateLimiter::for('photo-confirm', fn (Request $request): Limit => Limit::perMinute(600)
            ->by('user:'.$request->user()?->id));

        // Cada selfie busca en las colecciones de todos los eventos con caras (1.11d).
        RateLimiter::for('face-data-erasure', fn (Request $request): Limit => Limit::perHour(30)
            ->by($request->ip())
            ->response(fn () => back()->withErrors(['selfie' => __('You tried too many times. Try again in an hour.')])));

        // Cada selfie busca en la colección de un evento (1.12b).
        RateLimiter::for('selfie-search', fn (Request $request): Limit => Limit::perHour(100)
            ->by($request->ip())
            ->response(fn () => back()->withErrors(['selfie' => __('You tried too many times. Try again in an hour.')])));

        // Con sesión cuenta por cuenta, para no frenar a los demás compradores
        // de la misma red; sin ella, por IP.
        $perUserOrIp = fn (Request $request, int $perUser, int $perIp): Limit => $request->user() !== null
            ? Limit::perHour($perUser)->by('user:'.$request->user()->id)
            : Limit::perHour($perIp)->by('ip:'.$request->ip());

        // Cada «Pagar» crea un intento en la pasarela (1.14).
        RateLimiter::for('payment', fn (Request $request): Limit => $perUserOrIp($request, 20, 60)
            ->response(fn () => back()->withErrors(['payment' => __('You tried too many times. Try again in an hour.')])));

        // Cada orden sin sesión puede crear una cuenta con cualquier correo (1.13).
        RateLimiter::for('checkout', fn (Request $request): Limit => $perUserOrIp($request, 10, 60)
            ->response(fn () => back()->withErrors(['cart' => __('You tried too many times. Try again in an hour.')])));

        // Cada código que se prueba en el resumen de pago (§3.5, 1.27): pocos,
        // para que nadie adivine códigos a fuerza de intentos.
        RateLimiter::for('coupon', fn (Request $request): Limit => $perUserOrIp($request, 20, 30)
            ->response(fn () => back()->withErrors(['coupon' => __('You tried too many times. Try again in an hour.')])));

        // Cada pedido envía un correo (1.16): pocos por correo, para no
        // llenarle la bandeja a nadie, y un tope por IP.
        RateLimiter::for('login-link', fn (Request $request): array => array_map(
            fn (Limit $limit): Limit => $limit->response(fn () => back()->withErrors(['email' => __('You tried too many times. Try again in an hour.')])),
            [
                Limit::perHour(5)->by('email:'.Str::lower(trim($request->string('email')->toString()))),
                Limit::perHour(100)->by('ip:'.$request->ip()),
            ],
        ));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
