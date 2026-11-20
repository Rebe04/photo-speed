<?php

namespace App\Actions\Purchases;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Photo;
use App\Models\PhotoDownload;
use App\Support\InAppBrowser;
use App\Support\Media;
use App\Support\PhotoAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * La descarga de una foto comprada (docs/ESPECIFICACION.md §4.3, tarea
 * 1.16): una URL temporal del original, que se baja como archivo. Quien la
 * pide ya pasó por la fórmula de acceso (PhotoAccess).
 *
 * Queda registrada en cada orden pagada del comprador que cubre la foto: con
 * una descarga, la orden ya no se puede deshacer (retracto, 1.19c). Las
 * órdenes van bloqueadas, como al deshacerlas (WithdrawOrder): una orden
 * deshecha mientras tanto ya no entrega la foto.
 */
class DownloadPhoto
{
    public function handle(Photo $photo, int $buyerId): string
    {
        DB::transaction(function () use ($photo, $buyerId): void {
            $orders = Order::query()
                ->where('buyer_id', $buyerId)
                ->where('event_id', $photo->event_id)
                ->where('status', OrderStatus::Paid)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->filter(fn (Order $order): bool => PhotoAccess::of($order->entitlements()->get())->whereKey($photo->id)->exists());

            abort_if($orders->isEmpty(), 404);

            PhotoDownload::query()->insertOrIgnore($orders->map(fn (Order $order): array => [
                'order_id' => $order->id,
                'photo_id' => $photo->id,
                'created_at' => now(),
            ])->values()->all());
        });

        // Si alguien dice que no pudo descargar, el log dice si lo intentó y
        // desde dónde (1.29): el navegador de Facebook no guarda archivos.
        Log::info('Purchased photo downloaded.', [
            'buyer_id' => $buyerId,
            'photo_id' => $photo->id,
            'in_app' => InAppBrowser::app(request()->userAgent()),
        ]);

        $photo->loadMissing('event');
        $filename = "{$photo->event->slug}-{$photo->id}.jpg";

        return Media::disk()->temporaryUrl(
            $photo->original_path,
            now()->addMinutes((int) config('photospeed.download_minutes')),
            ['ResponseContentDisposition' => "attachment; filename=\"{$filename}\""],
        );
    }
}
