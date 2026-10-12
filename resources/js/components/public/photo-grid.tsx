import { Check } from 'lucide-react';
import { useEffect, useState } from 'react';
import { FocusBrackets } from '@/components/motion/focus-brackets';
import { formatFigure } from '@/components/motion/number-roll';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { PhotoViewer } from '@/components/public/photo-viewer';
import type { PhotoCartState } from '@/components/public/photo-viewer';
import { Button } from '@/components/ui/button';
import { formatCameraTime } from '@/lib/format';
import { shouldAnimateItem, staggerDelay } from '@/lib/motion';
import { cn } from '@/lib/utils';
import type { EventPhoto } from '@/types/media';

type PhotoGridProps = {
    photos: EventPhoto[];
    /** Precio de la foto suelta, en pesos colombianos enteros. */
    price?: number;
    /** Sin él la grilla solo muestra las fotos (las de un paquete ya pagado). */
    cartState?: (photo: EventPhoto) => PhotoCartState;
    onAdd?: (photo: EventPhoto) => void;
    className?: string;
};

/**
 * Galería de fotos del competidor (resultados por dorsal y fotos no
 * identificadas): grilla con la hora de cada foto y su botón de compra, y la
 * vista ampliada al tocarla. Sin `cartState`, solo las muestra. Necesita las funciones de arrastre de Motion
 * (`LazyMotion` con `domMax`) en la página.
 */
export function PhotoGrid({
    photos,
    price,
    cartState,
    onAdd,
    className,
}: PhotoGridProps) {
    const [open, setOpen] = useState<number | null>(null);
    const [arrived, setArrived] = useState(false);

    // Los corchetes se cierran cuando las fotos ya están en pantalla.
    useEffect(() => {
        const id = window.requestAnimationFrame(() => setArrived(true));

        return () => window.cancelAnimationFrame(id);
    }, []);

    return (
        <>
            <ul
                className={cn(
                    'grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 lg:grid-cols-4',
                    className,
                )}
            >
                {photos.map((photo, index) => {
                    const state = cartState?.(photo);

                    return (
                        <li
                            key={photo.id}
                            // Entrada en CSS: las fotos son contenido crítico y
                            // no deben esperar a JavaScript.
                            className={
                                shouldAnimateItem(index)
                                    ? 'animate-page-in motion-reduce:animate-fade-in'
                                    : undefined
                            }
                            style={{
                                animationDelay: `${staggerDelay(index)}s`,
                            }}
                        >
                            <FocusBrackets
                                active={arrived}
                                size={14}
                                delay={0.2 + staggerDelay(index)}
                            >
                                <button
                                    type="button"
                                    data-photo-id={photo.id}
                                    onClick={() => setOpen(index)}
                                    className="block w-full overflow-hidden rounded-sm bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                    aria-label={`Ver foto ${index + 1} de ${photos.length} en grande`}
                                >
                                    <ResponsiveImage
                                        picture={photo.image}
                                        sizes="(min-width: 1024px) 25vw, (min-width: 640px) 33vw, 50vw"
                                        priority={index < 2}
                                        className="aspect-[2/3] w-full object-cover"
                                    />
                                </button>
                            </FocusBrackets>
                            <p className="mt-2 text-exif text-muted-foreground">
                                {formatCameraTime(photo.exif.takenAt)}
                            </p>
                            {state === 'available' && (
                                <Button
                                    variant="outline"
                                    className="mt-2 h-11 w-full bg-transparent"
                                    onClick={() => onAdd?.(photo)}
                                >
                                    Agregar ·{' '}
                                    <span className="text-figure">
                                        {formatFigure(price ?? 0, 'cop')}
                                    </span>
                                </Button>
                            )}
                            {(state === 'in-cart' ||
                                state === 'in-package') && (
                                <p className="mt-2 flex h-11 items-center justify-center gap-1.5 text-sm text-muted-foreground">
                                    <Check
                                        aria-hidden
                                        className="size-4 text-success-foreground"
                                    />
                                    {state === 'in-cart'
                                        ? 'En tu carrito'
                                        : 'En tu paquete'}
                                </p>
                            )}
                        </li>
                    );
                })}
            </ul>

            <PhotoViewer
                photos={photos}
                index={open}
                onIndexChange={setOpen}
                onClose={() => setOpen(null)}
                price={price ?? 0}
                cartState={cartState ?? (() => 'sales-ended')}
                onAdd={onAdd ?? (() => {})}
                action={cartState ? undefined : () => null}
            />
        </>
    );
}
