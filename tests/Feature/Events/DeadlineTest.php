<?php

use App\Support\Deadline;

/*
 * Cierres con hora opcional (tarea 1.32): sin hora cubren el día entero, en
 * hora de Colombia.
 */

test('without a time the deadline covers the whole day in Colombia', function () {
    $closesAt = Deadline::at('2026-11-16');

    expect($closesAt->toIso8601String())->toBe('2026-11-16T23:59:59-05:00')
        ->and(Deadline::at('2026-11-16', '')->toIso8601String())->toBe('2026-11-16T23:59:59-05:00')
        ->and(Deadline::timeOf($closesAt))->toBeNull()
        ->and(Deadline::format($closesAt))->toBe('16 de noviembre');
});

test('with a time the deadline closes at that minute', function () {
    $closesAt = Deadline::at('2026-11-16', '18:00');

    expect($closesAt->toIso8601String())->toBe('2026-11-16T18:00:00-05:00')
        ->and(Deadline::timeOf($closesAt))->toBe('18:00')
        ->and(Deadline::format($closesAt))->toStartWith('16 de noviembre, 6:00');
});

test('an invalid date or time gives no deadline', function (mixed $date, mixed $time) {
    expect(Deadline::at($date, $time))->toBeNull();
})->with([
    'no date' => [null, null],
    'not a date' => ['16/11/2026', null],
    'impossible date' => ['2026-02-30', null],
    'not a time' => ['2026-11-16', '6pm'],
    'impossible time' => ['2026-11-16', '24:00'],
]);
