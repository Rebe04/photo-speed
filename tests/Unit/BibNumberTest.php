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
