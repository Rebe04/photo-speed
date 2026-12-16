import { PurchasedPhotoGrid } from '@/components/public/purchased-photo-grid';
import { PhotoDownloadMark } from '@/components/sales/order-downloads';
import type { PhotoDownloadStatus } from '@/components/sales/order-downloads';
import { StatusNotice } from '@/components/status-notice';
import type { PurchasedPhoto } from '@/types/purchases';

export type OrderDeliveryData = {
    /** Falso mientras la cola crea los derechos de la orden recién pagada. */
    ready: boolean;
    /** Lo que el comprador puede descargar hoy de la orden. */
    photos: PurchasedPhoto[];
};

/**
 * Entregar las fotos de una orden pagada por otro medio, como WhatsApp
 * (tarea 1.30), en la orden del admin y en la que abre el organizador. Cada
 * foto se ve en grande con marca de agua, y al descargarla cuenta como
 * entregada: la orden ya no se puede deshacer (retracto, 1.19c).
 */
export function OrderDelivery({
    delivery,
    downloads,
}: {
    delivery: OrderDeliveryData;
    /** En la orden del admin: si el comprador ya bajó cada foto y cuándo. */
    downloads?: Record<number, PhotoDownloadStatus>;
}) {
    return (
        <section aria-labelledby="order-delivery" className="grid gap-3">
            <h2 id="order-delivery" className="text-lg font-semibold">
                Entregar las fotos
            </h2>
            <p className="text-sm text-muted-foreground">
                Descárgalas para mandárselas al comprador, por ejemplo por
                WhatsApp. Al descargar una, la orden cuenta como entregada y ya
                no se puede deshacer. Verlas en grande no cuenta.
            </p>

            {!delivery.ready ? (
                <StatusNotice tone="warning" title="Preparando las fotos">
                    La orden se acaba de pagar y sus fotos se están preparando.
                    Vuelve a cargar la página en unos segundos.
                </StatusNotice>
            ) : delivery.photos.length === 0 ? (
                <p className="rounded-lg border p-4 text-sm text-muted-foreground">
                    Esta orden todavía no tiene fotos para descargar. Un paquete
                    recibe fotos hasta que cierra la subida.
                </p>
            ) : (
                <PurchasedPhotoGrid
                    photos={delivery.photos}
                    footer={
                        downloads
                            ? (photo) => (
                                  <PhotoDownloadMark
                                      download={downloads[photo.id]}
                                      className="mt-2"
                                  />
                              )
                            : undefined
                    }
                />
            )}
        </section>
    );
}
