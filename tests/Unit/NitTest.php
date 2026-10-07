<?php

use App\Rules\Nit;

test('the check digit follows the DIAN algorithm', function (string $nit, int $digit) {
    expect(Nit::checkDigit($nit))->toBe($digit);
})->with([
    'DIAN' => ['800197268', 4],
    'Banco de Bogotá' => ['860002964', 4],
    'demo organizer' => ['900123456', 8],
]);
