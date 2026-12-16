<?php

namespace App\Actions\Purchases;

use App\Enums\DownloadSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PhotoArchive;
use App\Models\PhotoDownload;
use App\Models\PhotoDownloadEvent;
use App\Models\User;
use App\Support\DownloadDevice;
use App\Support\InAppBrowser;
use App\Support\Media;
use App\Support\PhotoAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * La descarga del ZIP con las fotos compradas en un evento
 * (docs/ESPECIFICACION.md §4.3, tarea 2.11): una URL temporal del ZIP, que
 * se baja como `{slug}-fotos.zip`.
 *
 * Cuenta como descargar cada foto que lleva, igual que DownloadPhoto: queda
 * en cada orden pagada que la cubre, y esas órdenes ya no se pueden deshacer
 * (retracto, 1.19c). Las órdenes van bloqueadas, como al deshacerlas: si una
 * se deshizo después de armar el ZIP, ya no se entrega (y la página pide uno
 * nuevo, sin esas fotos).
 *
 * Cada foto del ZIP también queda en PhotoDownloadEvent, como descargada
 * en el ZIP, con la hora y el dispositivo.
 */
class DownloadPhotoArchive
{
    public function handle(PhotoArchive $archive, User $buyer): string
    {
        abort_unless($archive->user_id === $buyer->id && $archive->isAvailable(), 404);

        DB::transaction(function () use ($archive, $buyer): void {
            $orders = Order::query()
                ->where('buyer_id', $buyer->id)
                ->where('event_id', $archive->event_id)
                ->where('status', OrderStatus::Paid)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $rows = [];
            $covered = [];

            foreach ($orders as $order) {
                $photoIds = PhotoAccess::of($order->entitlements()->get())
                    ->whereIn('photos.id', $archive->photo_ids)
                    ->pluck('photos.id');

                foreach ($photoIds as $photoId) {
                    $rows[] = ['order_id' => $order->id, 'photo_id' => (int) $photoId, 'created_at' => now()];
                    $covered[(int) $photoId] = true;
                }
            }

            abort_if(count($covered) < count($archive->photo_ids), 404);

            foreach (array_chunk($rows, 500) as $chunk) {
                PhotoDownload::query()->insertOrIgnore($chunk);
            }

            $device = DownloadDevice::fromUserAgent(request()->userAgent())->toArray();
            $events = array_map(fn (array $row): array => [...$row, 'source' => DownloadSource::Archive->value, ...$device], $rows);

            foreach (array_chunk($events, 500) as $chunk) {
                PhotoDownloadEvent::query()->insert($chunk);
            }
        });

        Log::info('Purchased photo archive downloaded.', [
            'buyer_id' => $buyer->id,
            'archive_id' => $archive->id,
            'photos' => count($archive->photo_ids),
            'in_app' => InAppBrowser::app(request()->userAgent()),
        ]);

        $archive->loadMissing('event');
        $filename = "{$archive->event->slug}-fotos.zip";

        return Media::disk()->temporaryUrl(
            (string) $archive->path,
            now()->addMinutes((int) config('photospeed.download_minutes')),
            ['ResponseContentDisposition' => "attachment; filename=\"{$filename}\""],
        );
    }
}
