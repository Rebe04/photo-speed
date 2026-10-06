import type { ReactNode } from 'react';
import { FocusBrackets } from '@/components/motion/focus-brackets';
import { PhotoCredit } from '@/components/photo/photo-credit';
import { cn } from '@/lib/utils';
import type { Credit } from '@/types/media';

type ViewfinderProps = {
    children: ReactNode;
    /** Línea de datos de exposición (arriba a la izquierda). */
    exposure?: string;
    /** Muestra el punto REC antes de la línea de exposición. */
    rec?: boolean;
    credit?: Credit;
    className?: string;
    /** Retraso de las esquinas al montarse. */
    bracketsDelay?: number;
};

/**
 * Marco de visor de cámara sobre una foto: esquinas de encuadre, datos de
 * exposición y crédito, con velos arriba y abajo para que el texto se lea.
 * La foto (children) debe llenar el marco (absolute inset-0).
 */
export function Viewfinder({
    children,
    exposure,
    rec = false,
    credit,
    className,
    bracketsDelay = 0.3,
}: ViewfinderProps) {
    return (
        <div
            className={cn(
                'relative isolate overflow-hidden bg-graphite-900',
                className,
            )}
        >
            {children}

            {exposure && (
                <>
                    <div
                        aria-hidden
                        className="pointer-events-none absolute inset-x-0 top-0 h-20 bg-linear-to-b from-graphite-950/75 to-transparent"
                    />
                    <p className="absolute top-4 left-5 flex items-center gap-2 text-exif text-paper/90">
                        {rec && (
                            <>
                                <span
                                    aria-hidden
                                    className="size-1.5 rounded-full bg-rec"
                                />
                                <span>REC</span>
                                <span aria-hidden>·</span>
                            </>
                        )}
                        <span>{exposure}</span>
                    </p>
                </>
            )}

            {credit && (
                <>
                    <div
                        aria-hidden
                        className="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-linear-to-t from-graphite-950/75 to-transparent"
                    />
                    <PhotoCredit
                        credit={credit}
                        className="absolute right-5 bottom-4 text-paper/85"
                    />
                </>
            )}

            <FocusBrackets
                tone="neutral"
                size={18}
                delay={bracketsDelay}
                className="pointer-events-none absolute inset-2.5 [&_span]:border-paper/90"
            />
        </div>
    );
}
