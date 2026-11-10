<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Detrás del proxy de Cloudflare (tarea 1.22): la IP del visitante y el
 * esquema llegan en X-Forwarded-For y X-Forwarded-Proto, y solo se les cree
 * si la conexión viene de los rangos de Cloudflare (config/cloudflare.php).
 * Los límites por IP y los registros de consentimiento dependen de esto.
 */

beforeEach(function () {
    Route::get('/_proxy-test', fn (Request $request) => [
        'ip' => $request->ip(),
        'secure' => $request->isSecure(),
        'host' => $request->getHost(),
    ]);
});

test('through Cloudflare the IP is the visitor one', function (string $cloudflare) {
    $this->withServerVariables(['REMOTE_ADDR' => $cloudflare])
        ->withHeader('X-Forwarded-For', '203.0.113.7')
        ->get('/_proxy-test')
        ->assertJson(['ip' => '203.0.113.7']);
})->with([
    'IPv4' => '173.245.48.10',
    'another IPv4 range' => '104.16.0.1',
    'IPv6' => '2606:4700::6810:84e5',
]);

test('a forged X-Forwarded-For sent through Cloudflare does not win', function () {
    // Cloudflare agrega al final la IP que se le conectó.
    $this->withServerVariables(['REMOTE_ADDR' => '172.64.0.5'])
        ->withHeader('X-Forwarded-For', '198.51.100.1, 203.0.113.7')
        ->get('/_proxy-test')
        ->assertJson(['ip' => '203.0.113.7']);
});

test('straight to the server the header is ignored', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->withHeader('X-Forwarded-For', '203.0.113.7')
        ->withHeader('X-Forwarded-Proto', 'https')
        ->get('http://localhost/_proxy-test')
        ->assertJson(['ip' => '198.51.100.20', 'secure' => false]);
});

test('the scheme comes from Cloudflare but not the host', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])
        ->withHeader('X-Forwarded-Proto', 'https')
        ->withHeader('X-Forwarded-Host', 'evil.example.com')
        ->get('http://localhost/_proxy-test')
        ->assertJson(['secure' => true, 'host' => 'localhost']);
});

test('the Cloudflare ranges have both families', function () {
    expect(config('cloudflare.ipv4'))->toContain('173.245.48.0/20')
        ->and(config('cloudflare.ipv6'))->toContain('2606:4700::/32');
});
