<?php

use App\Support\BusinessDays;
use Carbon\CarbonImmutable;

/*
 * Días hábiles en Colombia (tarea 1.19c): de lunes a viernes, sin los
 * festivos de la Ley 51 de 1983. Los años se comparan con los calendarios
 * oficiales.
 */

test('the holidays of a year match the official calendar', function (int $year, array $holidays) {
    expect(BusinessDays::holidaysOf($year))->toBe($holidays);
})->with([
    // En 2025, San Pedro y el Sagrado Corazón caen el mismo lunes 30 de junio.
    '2025' => [2025, [
        '2025-01-01', '2025-01-06', '2025-03-24', '2025-04-17', '2025-04-18', '2025-05-01',
        '2025-06-02', '2025-06-23', '2025-06-30', '2025-07-20', '2025-08-07', '2025-08-18',
        '2025-10-13', '2025-11-03', '2025-11-17', '2025-12-08', '2025-12-25',
    ]],
    '2026' => [2026, [
        '2026-01-01', '2026-01-12', '2026-03-23', '2026-04-02', '2026-04-03', '2026-05-01',
        '2026-05-18', '2026-06-08', '2026-06-15', '2026-06-29', '2026-07-20', '2026-08-07',
        '2026-08-17', '2026-10-12', '2026-11-02', '2026-11-16', '2026-12-08', '2026-12-25',
    ]],
]);

test('a fixed holiday stays on its date, even on a weekend', function () {
    // El 20 de julio de 2025 fue domingo y no pasó al lunes.
    expect(BusinessDays::isHoliday(CarbonImmutable::parse('2025-07-20')))->toBeTrue()
        ->and(BusinessDays::isHoliday(CarbonImmutable::parse('2025-07-21')))->toBeFalse();
});

test('business days skip weekends and holidays', function (string $from, int $days, string $expected) {
    expect(BusinessDays::add(CarbonImmutable::parse($from), $days)->toDateString())->toBe($expected);
})->with([
    'from a Monday' => ['2026-10-19 10:00', 5, '2026-10-26'],
    'from a Friday, over the Monday holiday' => ['2026-10-09 15:00', 5, '2026-10-19'],
    'from a Saturday' => ['2026-10-17 09:00', 5, '2026-10-23'],
    'from a holiday' => ['2026-10-12 08:00', 1, '2026-10-13'],
    'over Holy Week' => ['2026-03-31 12:00', 5, '2026-04-09'],
    'over the new year' => ['2026-12-30 18:00', 3, '2027-01-05'],
]);

test('a weekday that is not a holiday is a business day', function () {
    expect(BusinessDays::isBusinessDay(CarbonImmutable::parse('2026-10-13')))->toBeTrue()
        ->and(BusinessDays::isBusinessDay(CarbonImmutable::parse('2026-10-12')))->toBeFalse()
        ->and(BusinessDays::isBusinessDay(CarbonImmutable::parse('2026-10-17')))->toBeFalse();
});
