<?php

namespace App\Support;

use App\Models\Event;
use App\Models\LoginLinkUse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * El enlace para entrar sin contraseña (docs/ESPECIFICACION.md §4.3, tarea
 * 1.16). Va firmado, vence y sirve una sola vez: cada uno lleva un `nonce`
 * que queda gastado al usarlo (`login_link_uses`). Lleva también el hash del
 * correo, para que deje de servir si la cuenta cambia de correo.
 *
 * Con un evento, lleva a sus fotos en «Mis compras» (el correo de compra).
 *
 * Todo lo que se valida sale de la URL firmada, nunca del cuerpo de la
 * petición: en un POST, el cuerpo tiene prioridad en `$request->input()` y
 * no está firmado.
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

    /**
     * Revisa el enlace con que llegó la petición. La firma se revisa antes de
     * buscar la cuenta: sin ella, nadie sabe qué ids existen.
     *
     * @return array{state: 'ready'|'used'|'invalid', user: User|null}
     */
    public static function inspect(Request $request): array
    {
        $invalid = ['state' => 'invalid', 'user' => null];

        if (! URL::hasCorrectSignature($request) || ! URL::signatureHasNotExpired($request) || self::nonce($request) === '') {
            return $invalid;
        }

        $id = $request->route('user');
        $user = is_string($id) && ctype_digit($id) ? User::query()->whereKey((int) $id)->first() : null;

        if ($user === null || ! hash_equals(self::hash($user), (string) $request->query('hash'))) {
            return $invalid;
        }

        $used = LoginLinkUse::query()->whereKey(self::key(self::nonce($request)))->exists();

        return ['state' => $used ? 'used' : 'ready', 'user' => $user];
    }

    /**
     * Gasta el enlace de la petición, ya revisado. Falso si ya se había
     * gastado: de dos clics al mismo tiempo, solo uno entra.
     */
    public static function consume(Request $request, User $user): bool
    {
        return DB::table('login_link_uses')->insertOrIgnore([
            'nonce_hash' => self::key(self::nonce($request)),
            'user_id' => $user->id,
            'expires_at' => CarbonImmutable::createFromTimestamp((int) $request->query('expires'), config('app.timezone')),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    /**
     * Adónde lleva el enlace: las fotos del evento, o todas las compras.
     */
    public static function destination(Request $request): string
    {
        $event = (string) $request->query('evento');

        return $event !== '' ? route('purchases.show', $event) : route('purchases.index');
    }

    /**
     * El enlace tal como llegó: la firma se revisa sobre la URL con sus
     * parámetros en ese orden.
     */
    public static function url(Request $request): string
    {
        return $request->url().'?'.$request->server->getString('QUERY_STRING');
    }

    public static function hash(User $user): string
    {
        return sha1(Str::lower($user->email));
    }

    private static function nonce(Request $request): string
    {
        $nonce = $request->query('nonce');

        return is_string($nonce) ? $nonce : '';
    }

    private static function key(string $nonce): string
    {
        return hash('sha256', $nonce);
    }
}
