<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Los cortes automáticos de liquidación (docs/ESPECIFICACION.md §3.4,
 * tarea 1.42): el 15 y el último día de cada mes (28 o 29 en febrero), a
 * las 8:00 a. m. en hora de Colombia. `payouts:settle` se programa con
 * estos valores en routes/console.php.
 */
final class SettlementSchedule
{
    public const int MID_MONTH_DAY = 15;

    public const string TIME = '08:00';

    /**
     * El próximo corte automático, desde `$from` (ahora, si no se da).
     */
    public static function next(?CarbonImmutable $from = null): CarbonImmutable
    {
        $from ??= CarbonImmutable::now();
        [$hour, $minute] = array_map('intval', explode(':', self::TIME));

        foreach ([$from, $from->startOfMonth()->addMonth()] as $month) {
            foreach ([$month->setDay(self::MID_MONTH_DAY), $month->endOfMonth()] as $day) {
                $cut = $day->setTime($hour, $minute);

                if ($cut->greaterThan($from)) {
                    return $cut;
                }
            }
        }

        // No llega aquí: el 15 del mes siguiente siempre es futuro.
        return $from->startOfMonth()->addMonth()->setDay(self::MID_MONTH_DAY)->setTime($hour, $minute);
    }
}
