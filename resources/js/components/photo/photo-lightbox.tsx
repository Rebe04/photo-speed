import { LazyMotion, domMax } from 'motion/react';
import type { ReactNode } from 'react';
import { PhotoViewer } from '@/components/public/photo-viewer';
import type { EventPhoto } from '@/types/media';

type PhotoLightboxProps = {
    photos: EventPhoto[];
    /** Foto abierta, o null si el visor está cerrado. */
    index: number | null;
    onIndexChange: (index: number) => void;
    onClose: () => void;
    /** Lo que va bajo la foto, como el botón para descargarla. */
    action?: (photo: EventPhoto) => ReactNode;
};

/**
 * Ver en grande las fotos de una orden, de Mis compras o las vendidas del
 * fotógrafo (tarea 1.30). Es el visor de la página del evento, sin carrito:
 * muestra la vista previa con marca de agua, así que verla no entrega la
 * foto ni cuenta como descarga. La miniatura que lo abre lleva
 * `data-photo-id` para que la foto viaje desde ella.
 */
export function PhotoLightbox({ action, ...props }: PhotoLightboxProps) {
    return (
        // El arrastre del visor necesita domMax.
        <LazyMotion features={domMax}>
            <PhotoViewer
                {...props}
                price={0}
                cartState={() => 'sales-ended'}
                onAdd={() => {}}
                action={action ?? (() => null)}
            />
        </LazyMotion>
    );
}
