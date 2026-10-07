import type { CSSProperties, ReactNode } from 'react';
import { cn } from '@/lib/utils';

const corners = [
    'top-0 left-0 border-t-2 border-l-2',
    'top-0 right-0 border-t-2 border-r-2',
    'right-0 bottom-0 border-r-2 border-b-2',
    'bottom-0 left-0 border-b-2 border-l-2',
];

type FrameCornersProps = {
    children?: ReactNode;
    className?: string;
    style?: CSSProperties;
    /** Largo de cada brazo de la esquina, en px. */
    size?: number;
};

/**
 * Esquinas de encuadre quietas, en CSS. Es la versión sin movimiento de
 * FocusBrackets para paneles, formularios y estados vacíos, donde la marca
 * no anima (docs/BRAND.md §9.4). El color se cambia con `[&_span]:border-*`.
 */
export function FrameCorners({
    children,
    className,
    style,
    size = 12,
}: FrameCornersProps) {
    return (
        <div className={cn('relative', className)} style={style}>
            {children}
            <span aria-hidden className="pointer-events-none absolute inset-0">
                {corners.map((corner) => (
                    <span
                        key={corner}
                        className={cn('absolute border-foreground', corner)}
                        style={{ width: size, height: size }}
                    />
                ))}
            </span>
        </div>
    );
}
