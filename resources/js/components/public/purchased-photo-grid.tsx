import {
    PhotoSaveHint,
    SavePhotoButton,
    usePhotoSaveMode,
} from '@/components/public/save-photo-button';
import { formatCameraTime } from '@/lib/format';
import { shouldAnimateItem, staggerDelay } from '@/lib/motion';
import { cn } from '@/lib/utils';
import type { PurchasedPhoto } from '@/types/purchases';

type PurchasedPhotoGridProps = {
    photos: PurchasedPhoto[];
    className?: string;
};

/**
 * Las fotos compradas (Mis compras y la orden pagada, tarea 1.16): su
 * miniatura sin marca de agua y el botón que descarga el original. El
 * enlace pasa por el servidor, que revisa el acceso y entrega una URL
 * temporal: por eso es un enlace normal y no de Inertia. En iPhone, el
 * botón la guarda en Fotos (SavePhotoButton, 1.26).
 */
export function PurchasedPhotoGrid({
    photos,
    className,
}: PurchasedPhotoGridProps) {
    const mode = usePhotoSaveMode();

    return (
        <>
            <ul
                className={cn(
                    'grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 lg:grid-cols-4',
                    className,
                )}
            >
                {photos.map((photo, index) => (
                    <li
                        key={photo.id}
                        className={
                            shouldAnimateItem(index)
                                ? 'animate-page-in motion-reduce:animate-fade-in'
                                : undefined
                        }
                        style={{ animationDelay: `${staggerDelay(index)}s` }}
                    >
                        <div className="overflow-hidden rounded-sm bg-muted">
                            <img
                                src={photo.thumb.src}
                                width={photo.thumb.width}
                                height={photo.thumb.height}
                                alt=""
                                loading={index < 4 ? 'eager' : 'lazy'}
                                decoding="async"
                                className="aspect-[2/3] w-full object-cover"
                            />
                        </div>
                        {photo.takenAt && (
                            <p className="mt-2 text-exif text-muted-foreground">
                                {formatCameraTime(photo.takenAt)}
                            </p>
                        )}
                        <SavePhotoButton
                            url={photo.downloadUrl}
                            fileName={`photospeed-${photo.id}.jpg`}
                            label={`la foto ${index + 1} de ${photos.length}`}
                            mode={mode}
                            className="mt-2"
                        />
                    </li>
                ))}
            </ul>
            <PhotoSaveHint mode={mode} />
        </>
    );
}
