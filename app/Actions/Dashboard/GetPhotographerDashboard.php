<?php

namespace App\Actions\Dashboard;

use App\Models\User;

/**
 * Props del panel del fotógrafo (resources/js/pages/photographer/dashboard.tsx).
 *
 * Las cifras son reales: hoy están en cero porque todavía no existen las
 * ventas ni el libro contable. Se conectan con `ledger_entries` en las tareas
 * 1.15 y 1.17, y la subida de fotos con la tarea 1.8.
 */
class GetPhotographerDashboard
{
    /**
     * @return array{
     *     period: string,
     *     event: array{slug: string, name: string, date: string}|null,
     *     balances: array{pending: int, available: int, paid: int},
     *     month: array{sales: int, net: int, photos: int},
     *     sales: list<array<string, mixed>>,
     *     uploadUrl: string|null,
     * }
     */
    public function handle(User $photographer): array
    {
        return [
            'period' => now()->format('Y-m'),
            'event' => null,
            'balances' => ['pending' => 0, 'available' => 0, 'paid' => 0],
            'month' => ['sales' => 0, 'net' => 0, 'photos' => 0],
            'sales' => [],
            'uploadUrl' => null,
        ];
    }
}
