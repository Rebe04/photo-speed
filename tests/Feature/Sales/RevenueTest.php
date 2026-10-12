<?php

use App\Support\Revenue;

/*
 * Las cuentas del reparto (§3.2, tarea 1.15), en pesos enteros: lo que
 * sobra del redondeo es de la plataforma y la suma cuadra exacta.
 */

test('the example of the specification adds up exactly', function () {
    $split = Revenue::split(45000, 1300, 1200, 800);
    $photographers = Revenue::byPhotos($split['photographers'], [10 => 6, 20 => 2]);

    expect($split)->toBe(['platform' => 5244, 'organizer' => 3496, 'photographers' => 34960])
        ->and($photographers)->toBe(['shares' => [10 => 26220, 20 => 8740], 'residue' => 0]);
});

test('the organizer and the photographers round down and the platform keeps the rest', function () {
    // Neto 10.001: el 5 % es 500,05 y el 80 % es 8.000,8.
    expect(Revenue::split(10001, 0, 1500, 500))->toBe(['platform' => 1501, 'organizer' => 500, 'photographers' => 8000]);
});

test('the photographers of a package round down and the rest goes to the platform', function () {
    expect(Revenue::byPhotos(100, [1 => 1, 2 => 1, 3 => 1]))->toBe(['shares' => [1 => 33, 2 => 33, 3 => 33], 'residue' => 1])
        ->and(Revenue::byPhotos(34960, []))->toBe(['shares' => [], 'residue' => 34960]);
});

test('an organizer at zero gets nothing', function () {
    expect(Revenue::split(12000, 1000, 1500, 0))->toBe(['platform' => 1650, 'organizer' => 0, 'photographers' => 9350]);
});

test('the gateway fee follows the tariff of the contract, with VAT, to the nearest peso', function (int $amount, int $fee) {
    expect(Revenue::gatewayFee($amount))->toBe($fee);
})->with([
    // (10.000 × 2,65 % + 700) × 1,19 = 1.148,35
    [10000, 1148],
    // (45.000 × 2,65 % + 700) × 1,19 = 2.252,075
    [45000, 2252],
    // (57.000 × 2,65 % + 700) × 1,19 = 2.630,495
    [57000, 2630],
]);

test('the gateway fee comes from the configuration', function () {
    config(['photospeed.gateway_fee' => ['rate_bps' => 300, 'fixed' => 0, 'vat_bps' => 0]]);

    expect(Revenue::gatewayFee(10000))->toBe(300);
});

test('the fee of an order is shared among its items by price and the rest goes to the most expensive', function () {
    // 2.000 × 12.000 / 69.000 = 347,8 y 2.000 × 45.000 / 69.000 = 1.304,3
    expect(Revenue::allocateFee([1 => 12000, 2 => 45000, 3 => 12000], 2000))->toBe([1 => 347, 2 => 1306, 3 => 347])
        ->and(Revenue::allocateFee([], 0))->toBe([]);
});

test('every split adds up to the price minus the fee and nobody gets less than zero', function () {
    mt_srand(15);

    foreach (range(1, 500) as $ignored) {
        $prices = array_map(fn (): int => mt_rand(1000, 5_000_000), range(1, mt_rand(1, 6)));
        $fee = Revenue::gatewayFee(array_sum($prices));
        $fees = Revenue::allocateFee($prices, $fee);
        $platformBps = mt_rand(0, 3000);
        $organizerBps = mt_rand(0, 2000);

        expect(array_sum($fees))->toBe($fee);

        foreach ($prices as $index => $price) {
            $split = Revenue::split($price, $fees[$index], $platformBps, $organizerBps);
            $photos = array_map(fn (): int => mt_rand(1, 40), range(1, mt_rand(1, 5)));
            $photographers = Revenue::byPhotos($split['photographers'], $photos);

            expect(array_sum($split))->toBe($price - $fees[$index])
                ->and(min($split))->toBeGreaterThanOrEqual(0)
                ->and(array_sum($photographers['shares']) + $photographers['residue'])->toBe($split['photographers'])
                ->and($photographers['residue'])->toBeLessThan(count($photos))
                ->and(min($photographers['shares']))->toBeGreaterThanOrEqual(0);
        }
    }
});
