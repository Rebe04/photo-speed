<?php

use App\Support\BibNumber;
use App\Support\BibReader;

test('a bib is kept as digits without leading zeros', function (string $text, ?string $bib) {
    expect(BibNumber::normalize($text))->toBe($bib);
})->with([
    ['1234', '1234'],
    ['0042', '42'],
    ['000', '0'],
    [' #318. ', '318'],
    ['(77)', '77'],
    ['KM5', null],
    ['10:45', null],
    ['12 34', null],
    ['١٢٣', null],
    ['', null],
    ['12345678901', null],
]);

test('the range of the event bounds the bib, and without it the number of digits', function (string $bib, ?int $min, ?int $max, bool $inRange) {
    expect(BibNumber::isInRange($bib, $min, $max, 6))->toBe($inRange);
})->with([
    ['1', 1, 500, true],
    ['500', 1, 500, true],
    ['501', 1, 500, false],
    ['0', 1, 500, false],
    ['9999999999', 1, 500, false],
    ['123456', null, null, true],
    ['1234567', null, null, false],
]);

test('the confidence is rounded to basis points before applying the thresholds', function () {
    $read = BibReader::read([
        ['Type' => 'WORD', 'DetectedText' => '1', 'Confidence' => 79.996],
        ['Type' => 'WORD', 'DetectedText' => '2', 'Confidence' => 59.994],
        ['Type' => 'WORD', 'DetectedText' => '3', 'Confidence' => 64.5],
    ], null, null);

    expect(array_column($read, 'confidence', 'bib_number'))->toBe([1 => 8000, 3 => 6450])
        ->and($read[0]['status']->value)->toBe('confirmed')
        ->and($read[0]['bbox'])->toBeNull()
        ->and($read[1]['status']->value)->toBe('suggested');
});

test('the first bib written with leading zeros sets the digits of the bibs', function (string $typed, ?int $digits) {
    expect(BibNumber::widthOf($typed))->toBe($digits);
})->with([
    ['0001', 4],
    ['001', 3],
    ['0', null],
    ['1', null],
    ['100', null],
]);

test('a bib is written with the digits of the event', function () {
    expect(BibNumber::pad(6, 3))->toBe('006')
        ->and(BibNumber::pad(1234, 3))->toBe('1234')
        ->and(BibNumber::pad(6, null))->toBe('6');
});

test('a reading is shorter when it has fewer digits than the bibs, counting its zeros', function (?string $text, ?int $digits, bool $shorter) {
    expect(BibNumber::isShorterThan($text, $digits))->toBe($shorter);
})->with([
    ['6', 3, true],
    ['06', 3, true],
    ['006', 3, false],
    ['#006.', 3, false],
    ['0006', 3, false],
    ['202', 3, false],
    ['6', null, false],
    [null, 3, false],
]);

test('with zero padded bibs the reader drops the shorter readings, even more confident ones', function () {
    $read = BibReader::read([
        ['Type' => 'WORD', 'DetectedText' => '6', 'Confidence' => 99.0],
        ['Type' => 'WORD', 'DetectedText' => '006', 'Confidence' => 85.0],
        ['Type' => 'WORD', 'DetectedText' => '9', 'Confidence' => 97.0],
        ['Type' => 'WORD', 'DetectedText' => '#202', 'Confidence' => 90.0],
    ], 1, 999, 3);

    expect(array_column($read, 'detected_text', 'bib_number'))->toBe([6 => '006', 202 => '#202'])
        ->and(array_column($read, 'confidence', 'bib_number'))->toBe([6 => 8500, 202 => 9000]);

    // Sin cifras fijas, el más confiable, con lo que se leyó.
    expect(array_column(BibReader::read([
        ['Type' => 'WORD', 'DetectedText' => '6', 'Confidence' => 99.0],
        ['Type' => 'WORD', 'DetectedText' => '006', 'Confidence' => 85.0],
    ], 1, 999), 'detected_text', 'bib_number'))->toBe([6 => '6']);
});
