<?php

namespace App\Actions\LinkPage;

use App\Models\LinkPageLink;
use Illuminate\Support\Facades\DB;

/**
 * Crea un enlace de la página de enlaces (al final de la lista) o cambia uno
 * que ya existe (tarea 1.31).
 */
class SaveLinkPageLink
{
    /**
     * @param  array{title: string, url: string, icon: string, is_active: bool}  $data
     */
    public function handle(array $data, ?LinkPageLink $link = null): LinkPageLink
    {
        if ($link !== null) {
            $link->update($data);

            return $link;
        }

        return DB::transaction(function () use ($data): LinkPageLink {
            // PostgreSQL no bloquea con un agregado: se bloquean las filas y se calcula aquí.
            $last = LinkPageLink::query()->lockForUpdate()->pluck('position')->max();

            $link = new LinkPageLink($data);
            $link->position = $last === null ? 0 : (int) $last + 1;
            $link->save();

            return $link;
        });
    }
}
