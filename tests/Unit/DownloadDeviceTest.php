<?php

use App\Support\DownloadDevice;

/*
 * El dispositivo de una descarga, en categorías gruesas sacadas del
 * User-Agent (PhotoDownloadEvent): no se guarda el User-Agent.
 */

test('the device of a download is read from the user agent', function (?string $userAgent, array $expected) {
    expect(DownloadDevice::fromUserAgent($userAgent)->toArray())->toBe($expected);
})->with([
    'iPhone Safari' => [
        'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
        ['device' => 'phone', 'os' => 'ios', 'browser' => 'safari', 'app' => null],
    ],
    'iPhone Chrome' => [
        'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/126.0.6478.54 Mobile/15E148 Safari/604.1',
        ['device' => 'phone', 'os' => 'ios', 'browser' => 'chrome', 'app' => null],
    ],
    'iPhone Facebook' => [
        'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/470.0.0.40.104;FBBV/123]',
        ['device' => 'phone', 'os' => 'ios', 'browser' => 'other', 'app' => 'facebook'],
    ],
    'Android Chrome' => [
        'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
        ['device' => 'phone', 'os' => 'android', 'browser' => 'chrome', 'app' => null],
    ],
    'Android tablet' => [
        'Mozilla/5.0 (Linux; Android 13; SM-X200) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        ['device' => 'tablet', 'os' => 'android', 'browser' => 'chrome', 'app' => null],
    ],
    'iPad' => [
        'Mozilla/5.0 (iPad; CPU OS 16_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.6 Mobile/15E148 Safari/604.1',
        ['device' => 'tablet', 'os' => 'ios', 'browser' => 'safari', 'app' => null],
    ],
    'Windows Edge' => [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
        ['device' => 'computer', 'os' => 'windows', 'browser' => 'edge', 'app' => null],
    ],
    'Mac Firefox' => [
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.5; rv:133.0) Gecko/20100101 Firefox/133.0',
        ['device' => 'computer', 'os' => 'macos', 'browser' => 'firefox', 'app' => null],
    ],
    'no user agent' => [
        null,
        ['device' => null, 'os' => null, 'browser' => null, 'app' => null],
    ],
]);
