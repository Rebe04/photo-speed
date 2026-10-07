import { m, useReducedMotionConfig } from 'motion/react';
import type { CSSProperties, ReactNode } from 'react';
import { adaptTransition, spring } from '@/lib/motion';
import { cn } from '@/lib/utils';

/** Distancia (px) desde la que llegan las esquinas antes de cerrarse. */
const TRAVEL = 10;

const corners = [
    { className: 'top-0 left-0 border-t-2 border-l-2', x: -1, y: -1 },
    { className: 'top-0 right-0 border-t-2 border-r-2', x: 1, y: -1 },
    { className: 'right-0 bottom-0 border-r-2 border-b-2', x: 1, y: 1 },
    { className: 'bottom-0 left-0 border-b-2 border-l-2', x: -1, y: 1 },
] as const;

type FocusBracketsProps = {
    /** Cuando pasa a true, las esquinas se cierran sobre el contenido. */
    active?: boolean;
    /** Sin hijos, las esquinas enmarcan el propio contenedor (p. ej. el visor del hero). */
    children?: ReactNode;
    className?: string;
    /** Posición calculada (p. ej. el recuadro del dorsal en una foto). */
    style?: CSSProperties;
    /** `brand` (rojo REC) para «te encontramos»; `neutral` para marcar sin énfasis. */
    tone?: 'brand' | 'neutral';
    /** Largo de cada brazo de la esquina, en px. */
    size?: number;
    /** Retraso en segundos, para escalonar varios resultados. */
    delay?: number;
};

/**
 * «Corchetes de enfoque»: cuatro esquinas que se cierran sobre un elemento.
 * Son decorativas: el mensaje («Encontramos 12 fotos con tu dorsal») va
 * siempre en texto. Con reduced motion las esquinas solo se funden.
 */
export function FocusBrackets({
    active = true,
    children,
    className,
    style,
    tone = 'brand',
    size = 16,
    delay = 0,
}: FocusBracketsProps) {
    const reduced = useReducedMotionConfig();

    return (
        <div className={cn('relative', className)} style={style}>
            {children}
            <span aria-hidden className="pointer-events-none absolute inset-0">
                {corners.map((corner) => {
                    const away = {
                        opacity: 0,
                        x: corner.x * TRAVEL,
                        y: corner.y * TRAVEL,
                    };

                    return (
                        <m.span
                            key={corner.className}
                            className={cn(
                                'absolute',
                                corner.className,
                                tone === 'brand'
                                    ? 'border-primary'
                                    : 'border-foreground',
                            )}
                            style={{ width: size, height: size }}
                            initial={away}
                            animate={active ? { opacity: 1, x: 0, y: 0 } : away}
                            transition={adaptTransition(
                                reduced,
                                spring.precise,
                                delay,
                            )}
                        />
                    );
                })}
            </span>
        </div>
    );
}
