<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Cierres con hora opcional (§3.1, 1.32): la subida y el fin de ventas se
 * eligen como día y, si el organizador quiere, una hora. Sin hora cubren el
 * día entero, hasta las 23:59:59 de Colombia.
 */
class Deadline
{
    /**
     * El cierre de ese día (AAAA-MM-DD) a esa hora (HH:MM), o al terminar el
     * día si no hay hora. Null si la fecha o la hora no son válidas.
     */
    public static function at(mixed $date, mixed $time = null): ?CarbonImmutable
    {
        if (! is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, config('app.timezone'));

        if ($day === null) {
            return null;
        }

        if ($time === null || $time === '') {
            return $day->endOfDay();
        }

        if (! is_string($time) || preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $clock) !== 1) {
            return null;
        }

        return $day->setTime((int) $clock[1], (int) $clock[2]);
    }

    /**
     * La hora del cierre (HH:MM) para el formulario, o null si cubre el día
     * entero.
     */
    public static function timeOf(?CarbonImmutable $closesAt): ?string
    {
        return $closesAt === null || self::isEndOfDay($closesAt) ? null : $closesAt->format('H:i');
    }

    /**
     * «16 de noviembre» o, con hora, «16 de noviembre, 6:00 pm».
     */
    public static function format(CarbonImmutable $closesAt): string
    {
        return $closesAt->translatedFormat(self::isEndOfDay($closesAt) ? 'j \d\e F' : 'j \d\e F, g:i a');
    }

    private static function isEndOfDay(CarbonImmutable $closesAt): bool
    {
        return $closesAt->format('H:i:s') === '23:59:59';
    }
}
