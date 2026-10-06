<?php

namespace App\Providers;

use Aws\Rekognition\RekognitionClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
