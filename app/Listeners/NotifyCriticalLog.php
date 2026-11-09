<?php

namespace App\Listeners;

use App\Notifications\CriticalLogged;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Manda por correo los `critical` del log (tarea 1.20): un pago que hay que
 * devolver a mano, un retracto que falló, un paquete repartido sin fotos.
 * Va a `photospeed.alerts_email`, como mucho un aviso igual cada
 * `alert_throttle_minutes`.
 */
class NotifyCriticalLog
{
    /** @var list<string> */
    private const array LEVELS = ['critical', 'alert', 'emergency'];

    /** Evita que un `critical` al mandar el aviso dispare otro. */
    private static bool $sending = false;

    public function handle(MessageLogged $event): void
    {
        $email = config('photospeed.alerts_email');

        if (! in_array($event->level, self::LEVELS, true) || ! is_string($email) || $email === '' || self::$sending) {
            return;
        }

        self::$sending = true;

        try {
            $key = 'critical-log:'.sha1($event->message);

            if (RateLimiter::tooManyAttempts($key, 1)) {
                return;
            }

            Notification::route('mail', $email)->notify(new CriticalLogged(
                $event->level,
                $event->message,
                $this->context($event->context),
                now()->toDateTimeString(),
            ));

            // Cuenta solo el aviso que salió: si la cola falla, el siguiente igual lo intenta.
            RateLimiter::hit($key, (int) config('photospeed.alert_throttle_minutes') * 60);
        } catch (Throwable) {
            // Sin Redis o sin cola el aviso no sale, pero el mensaje ya quedó
            // en el log. Un error aquí no puede romper lo que lo registró.
        } finally {
            self::$sending = false;
        }
    }

    /**
     * El contexto como texto, para el correo y para la cola.
     *
     * @param  array<array-key, mixed>  $context
     * @return array<string, string>
     */
    private function context(array $context): array
    {
        $lines = [];

        foreach ($context as $key => $value) {
            $lines[(string) $key] = match (true) {
                $value instanceof Throwable => $value::class.': '.$value->getMessage(),
                is_string($value) => $value,
                is_scalar($value) || $value === null => var_export($value, true),
                default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
            };
        }

        return $lines;
    }
}
