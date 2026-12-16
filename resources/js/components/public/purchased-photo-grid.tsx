import { useState } from 'react';
import type { ReactNode } from 'react';
import { PhotoLightbox } from '@/components/photo/photo-lightbox';
import {
    PhotoSaveHint,
    SavePhotoButton,
    usePhotoSaveMode,
} from '@/components/public/save-photo-button';
import { formatCameraTime } from '@/lib/format';
import { shouldAnimateItem, staggerDelay } from '@/lib/motion';
import { cn } from '@/lib/utils';
import type { EventPhoto } from '@/types/media';
import type { PurchasedPhoto } from '@/types/purchases';

type PurchasedPhotoGridProps = {
    photos: PurchasedPhoto[];
    /**
     * Falso dentro del navegador de Facebook o Instagram (1.29): ahí la
     * descarga no se guarda en el teléfono, y bajarla igual cerraría el
     * retracto. Las fotos se siguen viendo en grande.
     */
    downloadable?: boolean;
    /** Algo más bajo cada foto, como si el comprador ya la descargó (admin). */
    footer?: (photo: PurchasedPhoto) => ReactNode;
    className?: string;
};

/**
 * Las fotos compradas (Mis compras y la orden pagada, tarea 1.16; también
 * las que entregan el admin y el organizador, 1.30): su miniatura sin marca
 * de agua y el botón que descarga el original. El enlace pasa por el
 * servidor, que revisa el acceso y entrega una URL temporal: por eso es un
 * enlace normal y no de Inertia. En iPhone, el botón la guarda en Fotos
 * (SavePhotoButton, 1.26).
 *
 * Al tocar la miniatura, la foto se abre en grande (PhotoLightbox, 1.30):
 * la vista previa con marca de agua, que no cuenta como descarga, con el
 * mismo botón debajo.
 */
export function PurchasedPhotoGrid({
    photos,
    downloadable = true,
    footer,
    className,
}: PurchasedPhotoGridProps) {
    const mode = usePhotoSaveMode();
    const [open, setOpen] = useState<number | null>(null);
    const views = photos.flatMap((photo) => (photo.view ? [photo.view] : []));
    const label = (id: number) =>
        `la foto ${photos.findIndex((photo) => photo.id === id) + 1} de ${photos.length}`;

    const saveButton = (photo: PurchasedPhoto, buttonClass?: string) => (
        <SavePhotoButton
            url={photo.downloadUrl}
            fileName={`photospeed-${photo.id}.jpg`}
            label={label(photo.id)}
            mode={mode}
            className={buttonClass}
        />
    );

    const viewerAction = (view: EventPhoto) => {
        const photo = photos.find((item) => item.id === view.id);

        return photo && downloadable
            ? saveButton(photo, 'h-12 text-base')
            : null;
    };

    return (
        <>
            <ul
                className={cn(
                    'grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 lg:grid-cols-4',
                    className,
                )}
            >
                {photos.map((photo, index) => {
                    const thumb = (
                        <img
                            src={photo.thumb.src}
                            width={photo.thumb.width}
                            height={photo.thumb.height}
                            alt=""
                            loading={index < 4 ? 'eager' : 'lazy'}
                            decoding="async"
                            className="aspect-[2/3] w-full object-cover"
                        />
                    );

                    return (
                        <li
                            key={photo.id}
                            className={
                                shouldAnimateItem(index)
                                    ? 'animate-page-in motion-reduce:animate-fade-in'
                                    : undefined
                            }
                            style={{
                                animationDelay: `${staggerDelay(index)}s`,
                            }}
                        >
                            {photo.view ? (
                                <button
                                    type="button"
                                    data-photo-id={photo.id}
                                    onClick={() =>
                                        setOpen(
                                            views.findIndex(
                                                (view) => view.id === photo.id,
                                            ),
                                        )
                                    }
                                    aria-label={`Ver ${label(photo.id)} en grande`}
                                    className="block w-full overflow-hidden rounded-sm bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                >
                                    {thumb}
                                </button>
                            ) : (
                                <div className="overflow-hidden rounded-sm bg-muted">
                                    {thumb}
                                </div>
                            )}
                            {photo.takenAt && (
                                <p className="mt-2 text-exif text-muted-foreground">
                                    {formatCameraTime(photo.takenAt)}
                                </p>
                            )}
                            {downloadable && saveButton(photo, 'mt-2')}
                            {footer?.(photo)}
                        </li>
                    );
                })}
            </ul>
            {downloadable && <PhotoSaveHint mode={mode} />}
            <PhotoLightbox
                photos={views}
                index={open}
                onIndexChange={setOpen}
                onClose={() => setOpen(null)}
                action={viewerAction}
            />
        </>
    );
}
