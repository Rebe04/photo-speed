import type { CSSProperties, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Posición de cada esquina y los dos lados que dibuja. */
const corners = [
    ['top-0 left-0', ['Top', 'Left']],
    ['top-0 right-0', ['Top', 'Right']],
    ['right-0 bottom-0', ['Right', 'Bottom']],
    ['bottom-0 left-0', ['Bottom', 'Left']],
] as const;

type FrameCornersProps = {
    children?: ReactNode;
    className?: string;
    style?: CSSProperties;
    /** Largo de cada brazo de la esquina, en px. */
    size?: number;
    /** Grosor del trazo, en px. */
    stroke?: number;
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
    stroke = 2,
}: FrameCornersProps) {
    return (
        <div className={cn('relative', className)} style={style}>
            {children}
            <span aria-hidden className="pointer-events-none absolute inset-0">
                {corners.map(([position, sides]) => (
                    <span
                        key={position}
                        className={cn(
                            'absolute border-solid border-foreground',
                            position,
                        )}
                        style={{
                            width: size,
                            height: size,
                            [`border${sides[0]}Width`]: stroke,
                            [`border${sides[1]}Width`]: stroke,
                        }}
                    />
                ))}
            </span>
        </div>
    );
}
