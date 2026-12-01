<?php

namespace App\Console\Commands;

use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Models\Entitlement;
use App\Support\BibNumber;
use App\Support\PackagePhotos;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

#[Signature('packages:keep-bib-photos {--dry-run : Solo lista los paquetes y las fotos, sin guardarlas}')]
#[Description('Guarda en los paquetes por cara ya pagados las fotos de su dorsal que la regla de la 1.36 les quitaría')]
class KeepPersonPackagePhotos extends Command
{
    /**
     * Hasta la 1.36, el paquete de una persona comprado sin dorsal (por
     * selfie) sumaba todas las fotos del dorsal que la cara le dio después,
     * también las de ese número unido a la cara de otra persona. Desde la
     * 1.36 solo suma las de ese dorsal leído sin cara (docs/ESPECIFICACION.md
     * §7). Para que nadie pierda lo que ya veía en «Mis compras», sus fotos
     * de la regla vieja que la nueva ya no cubre se guardan en su derecho
     * (`entitlement_photos`). Repetirlo no hace daño.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rows = [];
        $total = 0;

        $packages = Entitlement::query()
            ->where('type', OrderItemType::Package)
            ->whereNull('bib_number')
            ->whereNotNull('face_person_id')
            ->whereHas('orderItem.order', fn (Builder $order) => $order->where('status', OrderStatus::Paid))
            ->whereHas('facePerson', fn (Builder $person) => $person->whereNotNull('bib_number'))
            ->with(['facePerson:id,bib_number', 'event:id,slug', 'event.rules:id,event_id,bib_digits', 'orderItem:id,order_id'])
            ->orderBy('id');

        foreach ($packages->lazyById() as $package) {
            $bib = (string) $package->facePerson?->bib_number;

            // La regla vieja: todas las fotos con su dorsal confirmado.
            $before = PackagePhotos::query($package->event_id, $bib, null, null, $package->created_at)->pluck('id');
            $now = PackagePhotos::of($package)->pluck('id');
            $missing = $before->diff($now)->values();

            if ($missing->isEmpty()) {
                continue;
            }

            $total += $missing->count();
            $rows[] = [
                $package->id,
                $package->orderItem->order_id,
                $package->event->slug,
                BibNumber::pad((int) $bib, $package->event->rules?->bib_digits),
                $missing->count(),
            ];

            if (! $dryRun) {
                $at = now();

                DB::table('entitlement_photos')->insertOrIgnore($missing->map(fn (int $photo): array => [
                    'entitlement_id' => $package->id,
                    'photo_id' => $photo,
                    'created_at' => $at,
                    'updated_at' => $at,
                ])->all());
            }
        }

        if ($rows === []) {
            $this->components->info('Ningún paquete por cara pierde fotos con la regla de la 1.36.');

            return self::SUCCESS;
        }

        $this->table(['Derecho', 'Orden', 'Evento', 'Dorsal', 'Fotos'], $rows);

        $this->components->info($dryRun
            ? sprintf('%d paquetes perderían %d fotos. Corre el comando sin --dry-run para guardarlas.', count($rows), $total)
            : sprintf('Se guardaron %d fotos en %d paquetes.', $total, count($rows)));

        return self::SUCCESS;
    }
}
