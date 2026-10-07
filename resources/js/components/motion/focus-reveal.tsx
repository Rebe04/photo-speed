import { m, useReducedMotionConfig } from 'motion/react';
import type { HTMLMotionProps } from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import {
    adaptTransition,
    focusIn,
    shouldAnimateItem,
    transition,
} from '@/lib/motion';

type FocusRevealProps = Omit<
    HTMLMotionProps<'img'>,
    'initial' | 'animate' | 'variants' | 'transition' | 'alt'
> & {
    /** Obligatorio: describe la foto (dorsal, disciplina, momento). */
    alt: string;
    /** Posición en la grilla. Solo los primeros MAX_ANIMATED_ITEMS se animan. */
    index?: number;
    /** `reveal` (600 ms) solo para la foto del hero o una foto ampliada. */
    emphasis?: 'normal' | 'reveal';
};

/**
 * `static`: visible sin animar (así llega del servidor y así queda si la foto
 * ya cargó al hidratar). `waiting`: oculta hasta que carga. `revealed`: enfocada.
 */
type Phase = 'static' | 'waiting' | 'revealed';

// Actualización funcional: la carga puede terminar antes de que React
// vuelva a renderizar con la fase `waiting`.
function reveal(phase: Phase): Phase {
    return phase === 'waiting' ? 'revealed' : phase;
}

/**
 * «Enfoque»: la foto pasa de desenfocada a nítida cuando termina de cargar.
 * Si ya estaba cargada (caché o SSR), se muestra sin animar: nunca se oculta
 * una foto que el usuario ya puede ver. Ponla dentro de un contenedor con
 * fondo (bg-muted) y proporción fija para que el espacio no salte.
 * Con reduced motion solo se funde.
 */
export function FocusReveal({
    index = 0,
    emphasis = 'normal',
    onLoad,
    onError,
    ...props
}: FocusRevealProps) {
    const reduced = useReducedMotionConfig();
    const ref = useRef<HTMLImageElement>(null);
    const [phase, setPhase] = useState<Phase>('static');
    const animated = shouldAnimateItem(index);

    useEffect(() => {
        const image = ref.current;

        if (animated && image && !image.complete) {
            setPhase('waiting');
        }
    }, [animated]);

    return (
        <m.img
            ref={ref}
            {...props}
            variants={focusIn}
            initial={false}
            animate={phase === 'waiting' ? 'hidden' : 'visible'}
            transition={
                phase === 'revealed'
                    ? adaptTransition(
                          reduced,
                          emphasis === 'reveal'
                              ? transition.reveal
                              : transition.focus,
                      )
                    : { duration: 0 }
            }
            onLoad={(event) => {
                setPhase(reveal);
                onLoad?.(event);
            }}
            // Si falla, se muestra igual (el navegador enseña el texto alternativo).
            onError={(event) => {
                setPhase(reveal);
                onError?.(event);
            }}
        />
    );
}
