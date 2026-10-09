import { AnimatePresence, m, useReducedMotionConfig } from 'motion/react';
import { CircleCheck } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { adaptTransition, transition } from '@/lib/motion';
import { cn } from '@/lib/utils';

/** Tiempo que se muestra la confirmación al agregar al carrito. */
const CONFIRMATION_MS = 2200;

/** Mensaje de confirmación que se borra solo. */
export function useCartToast(): [string | null, (message: string) => void] {
    const [message, setMessage] = useState<string | null>(null);

    useEffect(() => {
        if (!message) {
            return;
        }

        const id = window.setTimeout(() => setMessage(null), CONFIRMATION_MS);

        return () => window.clearTimeout(id);
    }, [message]);

    return [message, useCallback((next: string) => setMessage(next), [])];
}

/**
 * «Foto agregada al carrito». La posición la da quien lo usa: sobre la
 * barra del paquete o fija al pie de la pantalla.
 */
export function CartToast({
    message,
    className,
}: {
    message: string | null;
    className?: string;
}) {
    const reduced = useReducedMotionConfig();

    return (
        <AnimatePresence>
            {message && (
                <m.p
                    key={message}
                    role="status"
                    className={cn(
                        'flex h-9 items-center gap-2 rounded-full border border-border bg-card px-4 text-sm whitespace-nowrap',
                        className,
                    )}
                    initial={{ opacity: 0, y: 6 }}
                    animate={{ opacity: 1, y: 0 }}
                    exit={{ opacity: 0 }}
                    transition={adaptTransition(reduced, transition.fade)}
                >
                    <CircleCheck
                        aria-hidden
                        className="size-4 text-success-foreground"
                    />
                    {message}
                </m.p>
            )}
        </AnimatePresence>
    );
}
