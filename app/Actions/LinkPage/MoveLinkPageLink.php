<?php

namespace App\Actions\LinkPage;

use App\Models\LinkPageLink;
use Illuminate\Support\Facades\DB;

/**
 * Mueve un enlace de la página de enlaces un lugar antes o después (tarea
 * 1.31). Las posiciones se vuelven a numerar de cero.
 */
class MoveLinkPageLink
{
    public function handle(LinkPageLink $link, bool $up): void
    {
        DB::transaction(function () use ($link, $up): void {
            /** @var list<int> $ids */
            $ids = array_values(array_map(intval(...), LinkPageLink::query()->ordered()->lockForUpdate()->pluck('id')->all()));
            $index = array_search($link->id, $ids, true);

            if ($index === false) {
                return;
            }

            $target = $up ? $index - 1 : $index + 1;

            if (! isset($ids[$target])) {
                return;
            }

            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

            foreach ($ids as $position => $id) {
                LinkPageLink::query()->whereKey($id)->update(['position' => $position]);
            }
        });
    }
}
