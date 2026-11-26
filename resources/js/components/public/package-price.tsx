import { formatFigure } from '@/components/motion/number-roll';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { PublicEvent } from '@/types/media';

/**
 * Precio vigente del paquete. Durante la preventa muestra el normal tachado
 * y hasta cuándo dura (§3.1); las fotos sueltas nunca tienen preventa.
 */
export function PackagePrice({
    event,
    align = 'end',
    className,
}: {
    event: Pick<
        PublicEvent,
        'packagePrice' | 'regularPackagePrice' | 'presaleOpen' | 'presaleEndsAt'
    >;
    align?: 'start' | 'end';
    className?: string;
}) {
    const price = (
        <span className="text-figure text-base">
            {formatFigure(event.packagePrice, 'cop')}
        </span>
    );

    if (!event.presaleOpen) {
        return <span className={className}>{price}</span>;
    }

    return (
        <span
            className={cn(
                'inline-flex flex-col gap-0.5',
                align === 'end' ? 'items-end' : 'items-start',
                className,
            )}
        >
            <span className="inline-flex items-baseline gap-2">
                <span className="sr-only">Precio normal:</span>
                <s className="text-figure text-sm text-muted-foreground">
                    {formatFigure(event.regularPackagePrice, 'cop')}
                </s>
                <span className="sr-only">, en preventa:</span>
                {price}
            </span>
            <span className="text-xs text-muted-foreground">
                {/* En la apertura manual sin abrir no hay hora (1.33). */}
                {event.presaleEndsAt
                    ? `Preventa hasta el ${formatDateTime(event.presaleEndsAt)}`
                    : 'Preventa hasta que abran las ventas'}
            </span>
        </span>
    );
}
