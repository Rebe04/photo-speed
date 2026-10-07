import type { SVGAttributes } from 'react';
import {
    LOGO_WIDTH,
    SYMBOL_BRACKETS,
    WORDMARK_PHOTO,
    WORDMARK_SPEED,
} from '@/components/brand/logo-paths';
import { cn } from '@/lib/utils';

type LogoProps = SVGAttributes<SVGSVGElement> & {
    /** Clases del punto REC. Por defecto usa el rojo de marca del tema (primary). */
    recClassName?: string;
};

/**
 * Símbolo: dos corchetes de enfoque en diagonal y el punto REC en la esquina
 * que falta. Los corchetes toman el color del texto (currentColor).
 */
export function LogoSymbol({ recClassName, className, ...props }: LogoProps) {
    return (
        <svg
            viewBox="0 0 32 32"
            fill="currentColor"
            aria-hidden
            {...props}
            className={className}
        >
            <path d={SYMBOL_BRACKETS} />
            <circle
                cx="25"
                cy="7"
                r="4"
                className={cn('fill-primary', recClassName)}
            />
        </svg>
    );
}

/** Logo completo: símbolo + wordmark. Úsalo con una altura (h-6, h-8) y w-auto. */
export function Logo({ recClassName, className, ...props }: LogoProps) {
    return (
        <svg
            viewBox={`0 0 ${LOGO_WIDTH} 32`}
            fill="currentColor"
            role="img"
            aria-label="PhotoSpeed"
            {...props}
            className={className}
        >
            <path d={SYMBOL_BRACKETS} />
            <circle
                cx="25"
                cy="7"
                r="4"
                className={cn('fill-primary', recClassName)}
            />
            <path d={WORDMARK_PHOTO} />
            <path d={WORDMARK_SPEED} />
        </svg>
    );
}

/** Solo el wordmark, para acompañar al símbolo cuando van separados. */
export function Wordmark({
    className,
    ...props
}: SVGAttributes<SVGSVGElement>) {
    return (
        <svg
            viewBox={`42 9 ${LOGO_WIDTH - 42} 14`}
            fill="currentColor"
            role="img"
            aria-label="PhotoSpeed"
            {...props}
            className={className}
        >
            <path d={WORDMARK_PHOTO} />
            <path d={WORDMARK_SPEED} />
        </svg>
    );
}
