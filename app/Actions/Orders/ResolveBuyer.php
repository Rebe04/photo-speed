<?php

namespace App\Actions\Orders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * El comprador de una orden (docs/ESPECIFICACION.md §2.1 y §12, decisión 7):
 * no hay compra anónima. Con sesión, su cuenta. Sin sesión, la cuenta de ese
 * correo: si existe se vincula, sin iniciar sesión ni decir que existía, y si
 * no se crea sin contraseña, con el rol de competidor y los términos que
 * aceptó. Entra con el enlace mágico de «Mis compras» (1.16).
 */
class ResolveBuyer
{
    public function handle(?User $user, ?string $email): User
    {
        if ($user !== null) {
            return $user;
        }

        $email = Str::lower(trim((string) $email));

        try {
            return $this->find($email) ?? $this->create($email);
        } catch (UniqueConstraintViolationException) {
            // Otro request creó la misma cuenta al mismo tiempo. Dentro de la
            // transacción de la orden, la de la cuenta vuelve a su savepoint.
            return $this->find($email) ?? throw new RuntimeException('The buyer account could not be resolved.');
        }
    }

    private function find(string $email): ?User
    {
        // El registro no pasa el correo a minúsculas.
        return User::query()->whereRaw('lower(email) = ?', [$email])->first();
    }

    private function create(string $email): User
    {
        return DB::transaction(function () use ($email): User {
            $user = User::create([
                // Provisional, hasta que la persona lo cambie en su cuenta.
                'name' => Str::limit(Str::before($email, '@'), 255, ''),
                'email' => $email,
                'password' => null,
            ]);

            $user->forceFill([
                'terms_version' => (string) config('photospeed.terms_version'),
                'terms_accepted_at' => now(),
            ])->save();

            $user->assignRole(Role::Athlete);

            return $user;
        });
    }
}
