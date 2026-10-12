<?php

namespace App\Providers;

use Aws\Rekognition\RekognitionClient;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        RateLimiter::for('checkout', fn (Request $request): Limit => Limit::perHour(10)
            ->by($request->user() !== null ? 'user:'.$request->user()->id : 'ip:'.$request->ip())
            ->response(fn () => back()->withErrors(['cart' => __('You tried too many times. Try again in an hour.')])));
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
