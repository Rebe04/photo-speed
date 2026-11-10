<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Protección contra bots de Cloudflare Turnstile (tarea 1.22) en el registro,
 * la búsqueda por selfie, «borrar mis datos» y «entrar con correo». El widget
 * del navegador (resources/js/components/turnstile.tsx) deja un token en el
 * campo `cf-turnstile-response`, y aquí se le pregunta a Cloudflare si es
 * válido. Cada token sirve una sola vez.
 *
 * - Sin las dos llaves no se pide: desplegar antes de crearlas no rompe nada,
 *   y en local y en las pruebas no hace falta. app:preflight avisa si faltan
 *   en producción.
 * - Un token que falta, que Cloudflare rechaza o que ya se usó no pasa.
 * - Si Cloudflare no responde o falla por dentro, sí pasa, con un aviso en el
 *   log: una caída suya el día de un festival no puede dejar sin búsqueda ni
 *   registro a los compradores, y los límites por IP siguen frenando a los
 *   bots. Lo mismo si rechaza la llave secreta: es un error de configuración
 *   nuestro y el log lo muestra.
 */
class Turnstile implements ValidationRule
{
    public const string FIELD = 'cf-turnstile-response';

    public const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Cloudflare: un token tiene como mucho 2.048 caracteres. */
    private const int MAX_LENGTH = 2048;

    /** Cloudflare no aceptó la llave secreta: no es culpa del token. */
    private const array SECRET_ERRORS = ['missing-input-secret', 'invalid-input-secret'];

    /** Se revisa aunque el campo no venga. */
    public bool $implicit = true;

    public function __construct(private readonly ?string $ip = null) {}

    public static function enabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    /**
     * La llave pública para el widget, o null si no se pide.
     */
    public static function siteKey(): ?string
    {
        return self::enabled() ? (string) config('services.turnstile.site_key') : null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! is_string($value) || $value === '' || strlen($value) > self::MAX_LENGTH) {
            // Sin token: el navegador envió antes de que Turnstile terminara,
            // o no cargó su script. Queda en el log para saber cuántos hay.
            Log::info('Turnstile: the form came without a valid token.', ['field' => $attribute]);
            $fail(self::message());

            return;
        }

        if (! $this->verify($value)) {
            $fail(self::message());
        }
    }

    public static function message(): string
    {
        return __('Confirm you are not a robot and try again.');
    }

    private function verify(string $token): bool
    {
        try {
            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(5)
                ->post(self::VERIFY_URL, [
                    'secret' => config('services.turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => $this->ip ?? request()->ip(),
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Turnstile did not answer: the form was let through.', ['error' => $exception->getMessage()]);

            return true;
        }

        $success = $response->json('success');

        // Una respuesta 4xx sin el formato de siempre no pasa: la pudo
        // provocar el token.
        if ($response->serverError() || ($response->successful() && ! is_bool($success))) {
            Log::warning('Turnstile failed: the form was let through.', ['status' => $response->status()]);

            return true;
        }

        if ($success === true) {
            return true;
        }

        return $this->letThroughServerError($response);
    }

    private function letThroughServerError(Response $response): bool
    {
        $codes = array_values(array_filter((array) $response->json('error-codes'), is_string(...)));

        if (in_array('internal-error', $codes, true)) {
            Log::warning('Turnstile failed: the form was let through.', ['codes' => $codes]);

            return true;
        }

        if (array_intersect($codes, self::SECRET_ERRORS) !== []) {
            Log::error('Turnstile rejected TURNSTILE_SECRET_KEY: the form was let through.', ['codes' => $codes]);

            return true;
        }

        // Rechazado (un bot, un token vencido o ya usado): el motivo queda en
        // el log para revisarlo si los compradores reclaman.
        Log::info('Turnstile rejected the token.', ['codes' => $codes]);

        return false;
    }
}
