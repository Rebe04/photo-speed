<?php

namespace App\Providers;

use App\Payments\FakeGateway;
use App\Payments\PaymentGateway;
use App\Payments\WompiGateway;
use Aws\Rekognition\RekognitionClient;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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
    }

    protected function configureRateLimiting(): void
    {
        // Cada selfie busca en las colecciones de todos los eventos con caras (1.11d).
        RateLimiter::for('face-data-erasure', fn (Request $request): Limit => Limit::perHour(10)
            ->by($request->ip())
            ->response(fn () => back()->withErrors(['selfie' => __('You tried too many times. Try again in an hour.')])));

        // Cada selfie busca en la colección de un evento (1.12b).
        RateLimiter::for('selfie-search', fn (Request $request): Limit => Limit::perHour(20)
            ->by($request->ip())
            ->response(fn () => back()->withErrors(['selfie' => __('You tried too many times. Try again in an hour.')])));

        // Cada orden sin sesión puede crear una cuenta con cualquier correo
        // (1.13). Con sesión cuenta por cuenta, para no frenar a los demás
        // compradores de la misma red.
        // Cada «Pagar» crea un intento en la pasarela (1.14).
        RateLimiter::for('payment', fn (Request $request): Limit => Limit::perHour(20)
            ->by($request->user() !== null ? 'user:'.$request->user()->id : 'ip:'.$request->ip())
            ->response(fn () => back()->withErrors(['payment' => __('You tried too many times. Try again in an hour.')])));

        RateLimiter::for('checkout', fn (Request $request): Limit => Limit::perHour(10)
            ->by($request->user() !== null ? 'user:'.$request->user()->id : 'ip:'.$request->ip())
            ->response(fn () => back()->withErrors(['cart' => __('You tried too many times. Try again in an hour.')])));

        // Cada pedido envía un correo (1.16): pocos por correo, para no
        // llenarle la bandeja a nadie, y un tope por IP.
        RateLimiter::for('login-link', fn (Request $request): array => array_map(
            fn (Limit $limit): Limit => $limit->response(fn () => back()->withErrors(['email' => __('You tried too many times. Try again in an hour.')])),
            [
                Limit::perHour(5)->by('email:'.Str::lower(trim($request->string('email')->toString()))),
                Limit::perHour(20)->by('ip:'.$request->ip()),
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
