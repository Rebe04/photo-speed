import { formatShortDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { SoldPhoto } from '@/types/sales';

type SoldPhotoCardProps = {
    photo: SoldPhoto;
    /** Las primeras de la galería cargan de una vez. */
    eager?: boolean;
    /** Abre la foto en grande (PhotoLightbox, 1.30), si tiene vista previa. */
    onOpen?: () => void;
    className?: string;
};

/**
 * Una foto vendida del fotógrafo (1.17): su miniatura sin marca de agua,
 * cuántas veces se vendió, suelta o en un paquete, y cuándo fue la última.
 * Al tocarla se ve en grande, con marca de agua (1.30).
 */
export function SoldPhotoCard({
    photo,
    eager,
    onOpen,
    className,
}: SoldPhotoCardProps) {
    const content = (
        <>
            <img
                src={photo.thumb.src}
                width={photo.thumb.width}
                height={photo.thumb.height}
                alt=""
                loading={eager ? 'eager' : 'lazy'}
                decoding="async"
                className="aspect-[2/3] w-full object-cover"
            />
            <p className="absolute top-2 left-2 rounded-sm bg-graphite-950/80 px-1.5 py-0.5 text-figure text-xs text-paper">
                ×{photo.times}
            </p>
        </>
    );

    return (
        <figure className={cn('min-w-0', className)}>
            {onOpen && photo.view ? (
                <button
                    type="button"
                    data-photo-id={photo.id}
                    onClick={onOpen}
                    aria-label={`Ver en grande la foto N.º ${photo.id}`}
                    className="relative block w-full overflow-hidden rounded-sm bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    {content}
                </button>
            ) : (
                <div className="relative overflow-hidden rounded-sm bg-muted">
                    {content}
                </div>
            )}
            <figcaption className="mt-2 grid gap-0.5">
                <span className="text-sm">
                    {photo.times === 1
                        ? 'Vendida 1 vez'
                        : `Vendida ${photo.times} veces`}
                </span>
                <span className="truncate text-exif text-muted-foreground">
                    {photo.event} · {formatShortDate(photo.lastSoldAt)}
                </span>
            </figcaption>
        </figure>
    );
}
