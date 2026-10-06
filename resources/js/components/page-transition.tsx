import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Transición entre páginas de Inertia: fundido de 200 ms con 4 px de
 * desplazamiento, en CSS. No tiene salida animada, así que nunca bloquea la
 * navegación ni retrasa el contenido. Se reinicia solo cuando cambia el
 * componente de página (no en recargas parciales de la misma página).
 */
export function PageTransition({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    const { component } = usePage();

    return (
        <div
            key={component}
            className={cn(
                'animate-page-in motion-reduce:animate-fade-in',
                className,
            )}
        >
            {children}
        </div>
    );
}
