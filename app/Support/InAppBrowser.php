<?php

namespace App\Support;

/**
 * El navegador interno de una app (tarea 1.29): Facebook, Instagram,
 * Messenger o TikTok abren los enlaces dentro de la app. Ahí las descargas
 * no se guardan en el teléfono y, al cerrar la app, la orden sin cuenta se
 * queda en ese navegador (pasó con la orden 34). Se reconoce por el
 * User-Agent, que cada app marca con su nombre.
 */
final class InAppBrowser
{
    /**
     * El orden importa: Messenger y a veces Instagram también llevan las
     * marcas de Facebook.
     *
     * @var array<string, string>
     */
    private const array APPS = [
        'instagram' => '/Instagram/i',
        'messenger' => '/FB_IAB\/(Orca|MESSENGER)|FBAN\/Messenger|MessengerForiOS|MessengerLite/i',
        'facebook' => '/FBAN|FBAV|FB_IAB|FB4A|FBIOS/',
        'tiktok' => '/musical_ly|BytedanceWebview|TikTok/i',
    ];

    /**
     * @return array{app: 'facebook'|'instagram'|'messenger'|'tiktok', os: 'android'|'ios'|'other'}|null
     */
    public static function detect(?string $userAgent): ?array
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }

        foreach (self::APPS as $app => $pattern) {
            if (preg_match($pattern, $userAgent) === 1) {
                return ['app' => $app, 'os' => self::os($userAgent)];
            }
        }

        return null;
    }

    /**
     * Solo la app, para el log.
     */
    public static function app(?string $userAgent): ?string
    {
        return self::detect($userAgent)['app'] ?? null;
    }

    /**
     * @return 'android'|'ios'|'other'
     */
    private static function os(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'Android') => 'android',
            preg_match('/iPhone|iPad|iPod/', $userAgent) === 1 => 'ios',
            default => 'other',
        };
    }
}
