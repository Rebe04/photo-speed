<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Días hábiles en Colombia: de lunes a viernes, sin festivos (Ley 51 de
 * 1983). Sirven al plazo del retracto (§9, decisión 23, tarea 1.19c).
 *
 * Los festivos son de tres clases:
 *
 * - Fijos: caen en su fecha aunque sea domingo.
 * - Ley Emiliani: si no caen en lunes, pasan al lunes siguiente.
 * - Los que dependen de la Pascua: jueves y viernes santo, y la Ascensión,
 *   el Corpus Christi y el Sagrado Corazón, que ya caen en lunes.
 */
final class BusinessDays
{
    /** Mes y día de los fijos. */
    private const array FIXED = [[1, 1], [5, 1], [7, 20], [8, 7], [12, 8], [12, 25]];

    /** Mes y día de los que pasan al lunes. */
    private const array MOVED_TO_MONDAY = [[1, 6], [3, 19], [6, 29], [8, 15], [10, 12], [11, 1], [11, 11]];

    /** Días desde el domingo de Pascua, ya en el día en que se celebran. */
    private const array FROM_EASTER = [-3, -2, 43, 64, 71];

    /** @var array<int, array<string, true>> festivos ya calculados, por año */
    private static array $holidays = [];

    /**
     * El día hábil número `$days` después de `$from`, sin contar el de
     * `$from`: de un viernes, 1 es el lunes siguiente si no es festivo.
     */
    public static function add(CarbonInterface $from, int $days): CarbonImmutable
    {
        $day = CarbonImmutable::parse($from)->startOfDay();

        while ($days > 0) {
            $day = $day->addDay();

            if (self::isBusinessDay($day)) {
                $days--;
            }
        }

        return $day;
    }

    public static function isBusinessDay(CarbonInterface $day): bool
    {
        return ! $day->isWeekend() && ! self::isHoliday($day);
    }

    public static function isHoliday(CarbonInterface $day): bool
    {
        return isset(self::holidays($day->year)[$day->format('Y-m-d')]);
    }

    /**
     * Los festivos del año, en orden. Dos pueden caer el mismo lunes (en
     * 2025, San Pedro y el Sagrado Corazón): se cuenta uno.
     *
     * @return list<string> fechas `Y-m-d`
     */
    public static function holidaysOf(int $year): array
    {
        $days = array_keys(self::holidays($year));
        sort($days);

        return $days;
    }

    /**
     * @return array<string, true>
     */
    private static function holidays(int $year): array
    {
        if (isset(self::$holidays[$year])) {
            return self::$holidays[$year];
        }

        $days = [];

        foreach (self::FIXED as [$month, $day]) {
            $days[] = self::date($year, $month, $day);
        }

        foreach (self::MOVED_TO_MONDAY as [$month, $day]) {
            $date = self::date($year, $month, $day);
            $days[] = $date->isMonday() ? $date : $date->next(CarbonInterface::MONDAY);
        }

        $easter = self::easter($year);

        foreach (self::FROM_EASTER as $offset) {
            $days[] = $easter->addDays($offset);
        }

        return self::$holidays[$year] = array_fill_keys(array_map(fn (CarbonImmutable $day): string => $day->format('Y-m-d'), $days), true);
    }

    /**
     * El domingo de Pascua del calendario gregoriano (algoritmo anónimo de
     * Meeus, Jones y Butcher), sin depender de la extensión calendar de PHP.
     */
    private static function easter(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return self::date($year, $month, $day);
    }

    private static function date(int $year, int $month, int $day): CarbonImmutable
    {
        return CarbonImmutable::parse(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }
}
