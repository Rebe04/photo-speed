<?php

namespace App\Actions\Home;

use App\Models\HomeImage;
use Illuminate\Support\Facades\DB;

/**
 * Mueve una foto de «Instantes» un lugar antes o después (1.24). Las
 * posiciones se vuelven a numerar de cero.
 */
class MoveHomeImage
{
    public function handle(HomeImage $image, bool $up): void
    {
        DB::transaction(function () use ($image, $up): void {
            /** @var list<int> $ids */
            $ids = array_values(array_map(intval(...), HomeImage::query()->inSection($image->section)->lockForUpdate()->pluck('id')->all()));
            $index = array_search($image->id, $ids, true);

            if ($index === false) {
                return;
            }

            $target = $up ? $index - 1 : $index + 1;

            if (! isset($ids[$target])) {
                return;
            }

            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

            foreach ($ids as $position => $id) {
                HomeImage::query()->whereKey($id)->update(['position' => $position]);
            }
        });
    }
}
