<?php

namespace App\Actions\Admin\Users;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de resources/js/pages/admin/users/index.tsx (tarea 1.25): los
 * usuarios, el más reciente primero, con búsqueda y filtros por rol y estado.
 */
class GetUsers
{
    public const int PER_PAGE = 25;

    /** Roles por los que se filtra (App\Enums\Role). */
    public const array ROLES = ['athlete', 'photographer', 'organizer', 'admin'];

    /** unverified: sin verificar el correo; disabled: deshabilitadas por el admin. */
    public const array STATUSES = ['unverified', 'disabled'];

    /**
     * @return array<string, mixed>
     */
    public function handle(string $search, ?string $role, ?string $status): array
    {
        $users = User::query()
            ->when($search !== '', fn (Builder $query) => $this->search($query, $search))
            ->when($role !== null, fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $role)))
            ->when($status === 'unverified', fn (Builder $query) => $query->whereNull('email_verified_at'))
            ->when($status === 'disabled', fn (Builder $query) => $query->whereNotNull('disabled_at'))
            ->with('roles:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'filters' => ['q' => $search, 'role' => $role, 'status' => $status],
            'total' => $users->total(),
            'users' => array_values(array_map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('name')->values()->all(),
                'createdAt' => $user->created_at?->toIso8601String(),
                'emailVerified' => $user->hasVerifiedEmail(),
                'disabled' => $user->isDisabled(),
            ], $users->items())),
            'pagination' => [
                'currentPage' => $users->currentPage(),
                'lastPage' => $users->lastPage(),
                'prevUrl' => $users->previousPageUrl(),
                'nextUrl' => $users->nextPageUrl(),
            ],
        ];
    }

    /**
     * Un número busca en el celular y el documento; lo demás, en el nombre y
     * el correo.
     *
     * @param  Builder<User>  $query
     */
    private function search(Builder $query, string $search): void
    {
        if (ctype_digit(str_replace([' ', '-', '+'], '', $search))) {
            $digits = '%'.preg_replace('/\D/', '', $search).'%';

            $query->where(fn (Builder $query) => $query
                ->where('phone', 'like', $digits)
                ->orWhere('document_number', 'like', $digits));

            return;
        }

        $like = '%'.addcslashes(mb_strtolower($search), '\\%_').'%';

        $query->where(fn (Builder $query) => $query
            ->whereRaw('lower(name) like ?', [$like])
            ->orWhereRaw('lower(email) like ?', [$like]));
    }
}
