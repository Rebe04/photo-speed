<?php

namespace App\Support;

/**
 * Desde qué dispositivo se descargó una foto (PhotoDownloadEvent), en
 * categorías gruesas que salen del User-Agent: tipo, sistema, navegador y,
 * si es el navegador interno de una app, cuál (InAppBrowser, 1.29). No se
 * guarda el User-Agent ni la IP: solo estas categorías.
 *
 * Un iPad reciente se presenta como Mac: queda como computador con macOS.
 */
final readonly class DownloadDevice
{
    /**
     * @param  'phone'|'tablet'|'computer'|null  $device
     * @param  'android'|'ios'|'windows'|'macos'|'linux'|'other'|null  $os
     * @param  'chrome'|'safari'|'firefox'|'edge'|'samsung'|'opera'|'other'|null  $browser
     * @param  'facebook'|'instagram'|'messenger'|'tiktok'|null  $app
     */
    public function __construct(
        public ?string $device,
        public ?string $os,
        public ?string $browser,
        public ?string $app,
    ) {}

    public static function fromUserAgent(?string $userAgent): self
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return new self(null, null, null, null);
        }

        $os = self::os($userAgent);

        return new self(
            self::device($userAgent, $os),
            $os,
            self::browser($userAgent),
            InAppBrowser::detect($userAgent)['app'] ?? null,
        );
    }

    /**
     * @return array{device: string|null, os: string|null, browser: string|null, app: string|null}
     */
    public function toArray(): array
    {
        return [
            'device' => $this->device,
            'os' => $this->os,
            'browser' => $this->browser,
            'app' => $this->app,
        ];
    }

    /**
     * @return 'android'|'ios'|'windows'|'macos'|'linux'|'other'
     */
    private static function os(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'Android') => 'android',
            preg_match('/iPhone|iPad|iPod/', $userAgent) === 1 => 'ios',
            str_contains($userAgent, 'Windows') => 'windows',
            str_contains($userAgent, 'Macintosh') => 'macos',
            preg_match('/Linux|X11|CrOS/', $userAgent) === 1 => 'linux',
            default => 'other',
        };
    }

    /**
     * @return 'phone'|'tablet'|'computer'
     */
    private static function device(string $userAgent, string $os): string
    {
        return match (true) {
            str_contains($userAgent, 'iPad') => 'tablet',
            $os === 'ios' => 'phone',
            $os === 'android' => str_contains($userAgent, 'Mobile') ? 'phone' : 'tablet',
            str_contains($userAgent, 'Mobile') => 'phone',
            default => 'computer',
        };
    }

    /**
     * El orden importa: casi todos dicen «Safari» y los de Chromium, además,
     * «Chrome».
     *
     * @return 'chrome'|'safari'|'firefox'|'edge'|'samsung'|'opera'|'other'
     */
    private static function browser(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'SamsungBrowser') => 'samsung',
            preg_match('/Edg(e|A|iOS)?\//', $userAgent) === 1 => 'edge',
            preg_match('/OPR\/|OPiOS|Opera/', $userAgent) === 1 => 'opera',
            preg_match('/Firefox\/|FxiOS/', $userAgent) === 1 => 'firefox',
            preg_match('/Chrome\/|CriOS/', $userAgent) === 1 => 'chrome',
            str_contains($userAgent, 'Safari') => 'safari',
            default => 'other',
        };
    }
}
