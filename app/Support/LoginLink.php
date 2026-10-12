<?php

namespace App\Support;

use App\Models\Event;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * El enlace para entrar sin contraseña (docs/ESPECIFICACION.md §4.3, tarea
 * 1.16). Va firmado, vence y sirve una sola vez: cada uno lleva un `nonce`
 * que queda gastado al usarlo. Lleva también el hash del correo, para que
 * deje de servir si la cuenta cambia de correo.
 *
 * Con un evento, lleva a sus fotos en «Mis compras» (el correo de compra).
 */
final class LoginLink
{
    public static function for(User $user, CarbonInterface $expiresAt, ?Event $event = null): string
    {
        return URL::temporarySignedRoute('login-link.show', $expiresAt, array_filter([
            'user' => $user->id,
            'nonce' => Str::random(40),
            'hash' => self::hash($user),
            'evento' => $event?->slug,
        ]));
    }

    /**
     * El enlace que se pide en /entrar-con-correo.
     */
    public static function requested(User $user): string
    {
        return self::for($user, now()->addMinutes((int) config('photospeed.login_link_minutes')));
    }

    /**
     * El del correo de compra, que lleva a las fotos del evento.
     */
    public static function purchase(User $user, Event $event): string
    {
        return self::for($user, now()->addDays((int) config('photospeed.purchase_link_days')), $event);
    }

    public static function hash(User $user): string
    {
        return sha1(Str::lower($user->email));
    }

    public static function isUsed(string $nonce): bool
    {
        return Cache::has(self::key($nonce));
    }

    /**
     * Gasta el enlace. Falso si ya se había gastado: de dos clics al mismo
     * tiempo, solo uno entra. Se recuerda hasta que vence, después ya no
     * hace falta.
     */
    public static function consume(string $nonce, CarbonInterface $expiresAt): bool
    {
        return Cache::add(self::key($nonce), true, $expiresAt);
    }

    private static function key(string $nonce): string
    {
        return 'login-link:used:'.hash('sha256', $nonce);
    }
}
