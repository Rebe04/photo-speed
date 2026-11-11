<?php

namespace App\Actions\Admin\Users;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de resources/js/pages/admin/users/show.tsx (tarea 1.25): los datos
 * de la cuenta, su estado y lo que hace en la plataforma, para dar soporte.
 */
class GetUserDetail
{
    /** Órdenes pagadas que se muestran; el resto está en Ventas. */
    public const int ORDERS = 10;

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user, User $admin): array
    {
        $user->loadMissing('roles:id,name', 'photographerProfile', 'organizerProfile', 'disabledBy:id,name');
        $user->loadCount([
            'enrollments',
            'photos',
            'events',
            'orders as paid_orders_count' => fn (Builder $orders) => $orders->where('status', OrderStatus::Paid),
        ]);

        $roles = $user->roles->pluck('name')->values()->all();
        $isPhotographer = in_array(Role::Photographer->value, $roles, true);
        $orders = $user->orders()
            ->where('status', OrderStatus::Paid)
            ->with('event:id,name')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->limit(self::ORDERS)
            ->get();

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'document' => $user->hasIdentityDocument()
                    ? $user->document_type?->label().' '.$user->document_number
                    : null,
                'roles' => $roles,
                'createdAt' => $user->created_at?->toIso8601String(),
                'emailVerifiedAt' => $user->email_verified_at?->toIso8601String(),
                'hasPassword' => $user->password !== null,
                'twoFactor' => $user->hasEnabledTwoFactorAuthentication(),
                'termsVersion' => $user->terms_version,
                'disabled' => $user->isDisabled() ? [
                    'at' => $user->disabled_at?->toIso8601String(),
                    'reason' => $user->disabled_reason,
                    'by' => $user->disabledBy?->name,
                ] : null,
            ],
            'photographer' => $isPhotographer ? [
                'status' => PhotographerProfile::applicationStatus($user->photographerProfile),
                'enrollments' => (int) $user->getAttribute('enrollments_count'),
                'photos' => (int) $user->getAttribute('photos_count'),
            ] : null,
            'organizer' => $user->organizerProfile !== null ? [
                'status' => $user->organizerProfile->status->value,
                'organization' => $user->organizerProfile->organization_name,
                'events' => (int) $user->getAttribute('events_count'),
            ] : null,
            'orders' => [
                'total' => (int) $user->getAttribute('paid_orders_count'),
                'latest' => $orders->map(fn (Order $order): array => [
                    'id' => $order->id,
                    'event' => $order->event->name,
                    'paidAt' => $order->paid_at?->toIso8601String(),
                    'subtotal' => $order->subtotal,
                ])->values()->all(),
            ],
            'hasBalance' => $isPhotographer || in_array(Role::Organizer->value, $roles, true),
            'can' => [
                'support' => $admin->can('support', $user),
                'disable' => $admin->can('disable', $user),
            ],
        ];
    }
}
