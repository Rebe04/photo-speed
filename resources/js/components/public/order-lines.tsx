import { Images } from 'lucide-react';
import { formatFigure } from '@/components/motion/number-roll';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { formatCameraTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { OrderDiscount, OrderLine, RemovedLine } from '@/types/orders';

/** «Foto · 7:42 a. m.», «Paquete · dorsal 2168», «Paquete · tus fotos por selfie». */
export function orderLineLabel(
    line: Pick<OrderLine, 'type' | 'bib'> & { photo?: OrderLine['photo'] },
): string {
    if (line.type === 'photo') {
        const time = formatCameraTime(line.photo?.exif.takenAt ?? null);

        return `Foto${time ? ` · ${time}` : ''}`;
    }

    return line.bib
        ? `Paquete · dorsal ${line.bib}`
        : 'Paquete · tus fotos por selfie';
}

/**
 * Los ítems del resumen de pago y de la orden (1.13), con los precios del
 * servidor y el total. La foto se ve con su marca de agua; el paquete,
 * con un ícono, porque incluye también las fotos que lleguen después.
 *
 * Con un cupón (§3.5, 1.27), el comprador ve un solo descuento sobre el
 * total, con su código: la suma de los precios, el descuento y lo que paga.
 * Una orden de $0 (cupón gratis o evento patrocinado, 1.28) dice «Gratis».
 */
export function OrderLines({
    lines,
    total,
    discount = null,
    className,
}: {
    lines: OrderLine[];
    /** Lo que se paga: con un cupón, ya con el descuento. */
    total: number;
    discount?: OrderDiscount | null;
    className?: string;
}) {
    return (
        <div className={cn('flex flex-col gap-4', className)}>
            <ul className="flex flex-col gap-3">
                {lines.map((line) => (
                    <li key={line.id} className="flex items-center gap-3">
                        {line.photo ? (
                            <ResponsiveImage
                                picture={line.photo.image}
                                sizes="56px"
                                className="aspect-[2/3] w-14 shrink-0 rounded-sm object-cover"
                            />
                        ) : (
                            <span className="flex aspect-[2/3] w-14 shrink-0 items-center justify-center rounded-sm bg-muted text-muted-foreground">
                                <Images aria-hidden className="size-5" />
                            </span>
                        )}
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm">
                                {orderLineLabel(line)}
                            </p>
                            {line.type === 'package' && (
                                <p className="text-xs text-muted-foreground">
                                    Incluye las fotos que se agreguen después.
                                </p>
                            )}
                        </div>
                        <span className="text-figure text-sm">
                            {/* El paquete del evento patrocinado (1.28). */}
                            {line.price === 0
                                ? 'Gratis'
                                : formatFigure(line.price, 'cop')}
                        </span>
                    </li>
                ))}
            </ul>
            <div className="flex flex-col gap-2 border-t border-border pt-4">
                {discount && discount.amount > 0 && (
                    <>
                        <p className="flex items-baseline justify-between text-sm">
                            <span className="text-muted-foreground">
                                Subtotal
                            </span>
                            <span className="text-figure">
                                {formatFigure(total + discount.amount, 'cop')}
                            </span>
                        </p>
                        <p className="flex items-baseline justify-between gap-3 text-sm">
                            <span className="min-w-0 text-muted-foreground">
                                Descuento{' '}
                                <span className="font-mono text-foreground">
                                    {discount.code}
                                </span>
                            </span>
                            <span className="text-figure text-success-foreground">
                                −{formatFigure(discount.amount, 'cop')}
                            </span>
                        </p>
                    </>
                )}
                <p className="flex items-baseline justify-between">
                    <span className="text-muted-foreground">Total</span>
                    <span className="text-figure text-xl">
                        {total === 0 ? 'Gratis' : formatFigure(total, 'cop')}
                    </span>
                </p>
            </div>
        </div>
    );
}

/**
 * Lo que el servidor quitó del carrito al revisarlo (PriceCart), con el
 * motivo: ya no se vende, ya viene en el paquete, la búsqueda por selfie
 * venció…
 */
export function RemovedLines({
    removed,
    className,
}: {
    removed: RemovedLine[];
    className?: string;
}) {
    if (removed.length === 0) {
        return null;
    }

    return (
        <section
            role="status"
            className={cn(
                'flex flex-col gap-2 rounded-lg border border-border bg-card p-4 text-sm',
                className,
            )}
        >
            <h2 className="font-medium">
                {removed.length === 1
                    ? 'Quitamos 1 ítem de tu carrito'
                    : `Quitamos ${removed.length} ítems de tu carrito`}
            </h2>
            <ul className="flex flex-col gap-1 text-muted-foreground">
                {removed.map((line) => (
                    <li key={line.id}>
                        <span className="text-foreground">
                            {line.type === 'photo'
                                ? 'Foto suelta'
                                : orderLineLabel(line)}
                        </span>
                        : {line.reason}
                    </li>
                ))}
            </ul>
        </section>
    );
}
