import { m } from 'motion/react';
import type { MotionStyle } from 'motion/react';
import type { Ref } from 'react';
import { FocusReveal } from '@/components/motion/focus-reveal';
import { focalPosition } from '@/lib/format';
import type { Focal, Picture } from '@/types/media';

type ResponsiveImageProps = {
    picture: Picture;
    /** Ancho en pantalla para que el navegador elija del srcset: "(min-width: 1024px) 33vw, 50vw". */
    sizes: string;
    className?: string;
    /** Imagen principal (LCP): carga inmediata y fetchpriority="high". */
    priority?: boolean;
    focal?: Focal;
    /** «Enfoque» al cargar. `reveal` (600 ms) solo para el hero o la vista ampliada. */
    reveal?: 'normal' | 'reveal';
    /** Posición en la grilla (solo se animan las primeras). */
    index?: number;
    /** Valores de movimiento (x, y, scale…): convierte la imagen en m.img. */
    style?: MotionStyle;
    ref?: Ref<HTMLImageElement>;
};

/**
 * Foto con srcset, proporción reservada (width/height) y punto focal.
 * Nunca usa lazy loading si es prioritaria.
 */
export function ResponsiveImage({
    picture,
    sizes,
    className,
    priority = false,
    focal,
    reveal,
    index = 0,
    style,
    ref,
}: ResponsiveImageProps) {
    const props = {
        src: picture.src,
        srcSet: picture.srcSet,
        sizes,
        alt: picture.alt,
        width: picture.width,
        height: picture.height,
        className,
        loading: priority ? ('eager' as const) : ('lazy' as const),
        decoding: 'async' as const,
        fetchPriority: priority ? ('high' as const) : ('auto' as const),
        draggable: false,
    };
    const objectPosition = focal ? focalPosition(focal) : undefined;

    if (reveal) {
        return (
            <FocusReveal
                {...props}
                emphasis={reveal}
                index={index}
                style={{ objectPosition, ...style }}
            />
        );
    }

    if (style) {
        return (
            <m.img ref={ref} {...props} style={{ objectPosition, ...style }} />
        );
    }

    return <img ref={ref} {...props} style={{ objectPosition }} />;
}
