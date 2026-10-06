import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { FrameCorners } from '@/components/brand/frame-corners';
import { cn } from '@/lib/utils';

type EmptyStateProps = {
    icon: LucideIcon;
    title: string;
    description: ReactNode;
    /** Llamados a la acción: el primero es el principal. */
    actions?: ReactNode;
    className?: string;
};

/**
 * Estado vacío: el ícono dentro de un encuadre, qué falta y qué hacer ahora.
 * Sin movimiento (docs/BRAND.md §9.4). Funciona en claro y en oscuro.
 */
export function EmptyState({
    icon: Icon,
    title,
    description,
    actions,
    className,
}: EmptyStateProps) {
    return (
        <div
            className={cn(
                'flex flex-col items-start gap-4 rounded-lg border bg-card p-5 sm:p-6',
                className,
            )}
        >
            <FrameCorners
                size={8}
                className="flex size-12 items-center justify-center [&_span]:border-muted-foreground/60"
            >
                <Icon aria-hidden className="size-5 text-muted-foreground" />
            </FrameCorners>
            <div className="flex max-w-prose flex-col gap-1.5">
                <h2 className="font-display text-lg leading-tight font-bold font-stretch-semi-expanded">
                    {title}
                </h2>
                <div className="text-sm text-pretty text-muted-foreground">
                    {description}
                </div>
            </div>
            {actions && (
                <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                    {actions}
                </div>
            )}
        </div>
    );
}
