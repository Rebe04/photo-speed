import { AnimatePresence, m } from 'motion/react';
import type { ReactNode } from 'react';
import { duration, ease, shutterBlade } from '@/lib/motion';
import { cn } from '@/lib/utils';

// Las hojas son decorativas: con reduced motion se ocultan por CSS y solo
// queda el fundido del contenido. No depende de JS, así que el HTML del
// servidor y el del cliente coinciden.
const bladeClass =
    'pointer-events-none absolute inset-x-0 h-1/2 bg-graphite-950 motion-reduce:hidden';

const content = {
    closed: {
        opacity: 0,
        transition: { duration: duration.instant, delay: duration.instant },
    },
    open: { opacity: 1, transition: { duration: duration.fast } },
};

type ShutterTransitionProps = {
    show: boolean;
    children: ReactNode;
    className?: string;
    onExitComplete?: () => void;
};

/**
 * «Obturador» de entrada y salida: el contenido aparece cuando dos hojas se
 * abren desde el centro y desaparece cuando se cierran. Para la vista
 * ampliada de una foto. Entrada: 240 ms; salida: 240 ms.
 */
export function ShutterTransition({
    show,
    children,
    className,
    onExitComplete,
}: ShutterTransitionProps) {
    return (
        <AnimatePresence onExitComplete={onExitComplete}>
            {show && (
                <m.div
                    key="shutter"
                    className={cn('relative overflow-hidden', className)}
                    initial="closed"
                    animate="open"
                    exit="closed"
                >
                    <m.div variants={content}>{children}</m.div>
                    <m.span
                        aria-hidden
                        className={cn(bladeClass, 'top-0 origin-top')}
                        variants={shutterBlade}
                    />
                    <m.span
                        aria-hidden
                        className={cn(bladeClass, 'bottom-0 origin-bottom')}
                        variants={shutterBlade}
                    />
                </m.div>
            )}
        </AnimatePresence>
    );
}

const flash = {
    duration: duration.instant + duration.fast,
    times: [0, 0.35, 0.45, 1],
    ease: ease.shutter,
};

type ShutterFlashProps = {
    /** Contador: cada vez que aumenta (desde 1) se dispara el obturador. */
    trigger: number;
    /** Retraso en segundos (p. ej. para que dispare cuando la foto ya llegó). */
    delay?: number;
    className?: string;
};

/**
 * Disparo único del obturador sobre un elemento (cierra y abre en 320 ms).
 * Para confirmar una compra. El padre debe tener `position: relative`.
 * Confirma visualmente; el mensaje de confirmación va siempre en texto.
 * Con reduced motion es un oscurecimiento breve, sin movimiento.
 */
export function ShutterFlash({
    trigger,
    delay = 0,
    className,
}: ShutterFlashProps) {
    if (trigger <= 0) {
        return null;
    }

    return (
        <span
            key={trigger}
            aria-hidden
            className={cn(
                'pointer-events-none absolute inset-0 overflow-hidden',
                className,
            )}
        >
            <m.span
                className={cn(bladeClass, 'top-0 origin-top')}
                initial={{ scaleY: 0 }}
                animate={{ scaleY: [0, 1, 1, 0] }}
                transition={{ ...flash, delay }}
            />
            <m.span
                className={cn(bladeClass, 'bottom-0 origin-bottom')}
                initial={{ scaleY: 0 }}
                animate={{ scaleY: [0, 1, 1, 0] }}
                transition={{ ...flash, delay }}
            />
            <m.span
                className="absolute inset-0 hidden bg-graphite-950 motion-reduce:block"
                initial={{ opacity: 0 }}
                animate={{ opacity: [0, 0.5, 0] }}
                transition={{ duration: duration.normal, delay }}
            />
        </span>
    );
}
