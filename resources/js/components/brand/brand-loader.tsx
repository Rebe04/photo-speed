import { BRACKET_END, BRACKET_START } from '@/components/brand/logo-paths';
import { cn } from '@/lib/utils';

type BrandLoaderProps = {
    className?: string;
    /** Texto para lectores de pantalla. */
    label?: string;
};

/**
 * Versión animada del símbolo para cargas largas (la primera carga de una
 * galería, un proceso que tarda). Los corchetes se cierran en 200 ms y el
 * punto REC parpadea como una cámara grabando. Con reduced motion solo se
 * funde el punto. Para esperas cortas usa Skeleton, no este loader.
 *
 * Antes de que cargue React, la misma animación está en
 * public/brand/photospeed-loader.svg.
 */
export function BrandLoader({
    className,
    label = 'Cargando…',
}: BrandLoaderProps) {
    return (
        <span
            role="status"
            className={cn('inline-flex size-12 text-foreground', className)}
        >
            <svg
                viewBox="0 0 32 32"
                fill="currentColor"
                aria-hidden
                className="size-full"
            >
                <path
                    d={BRACKET_START}
                    className="animate-bracket-in-start motion-reduce:animate-none"
                />
                <path
                    d={BRACKET_END}
                    className="animate-bracket-in-end motion-reduce:animate-none"
                />
                <circle
                    cx="25"
                    cy="7"
                    r="4"
                    className="origin-center animate-rec fill-primary motion-reduce:animate-rec-fade"
                    style={{ transformBox: 'fill-box' }}
                />
            </svg>
            <span className="sr-only">{label}</span>
        </span>
    );
}
