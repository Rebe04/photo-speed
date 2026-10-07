import { formatBps, formatCop } from '@/lib/format';
import { cn } from '@/lib/utils';

type FeeSplitProps = {
    /** Precio de ejemplo, en pesos. */
    price: number;
    platformFeeBps: number;
    organizerFeeBps: number;
    className?: string;
};

/**
 * Cómo se reparte una venta (docs/ESPECIFICACION.md §3.2), con las mismas
 * cuentas del backend: comisiones redondeadas hacia abajo y el resto para
 * los fotógrafos. Se calcula antes de la comisión de la pasarela, que se
 * descuenta primero.
 */
export function FeeSplit({
    price,
    platformFeeBps,
    organizerFeeBps,
    className,
}: FeeSplitProps) {
    const platform = Math.floor((price * platformFeeBps) / 10000);
    const organizer = Math.floor((price * organizerFeeBps) / 10000);
    const photographers = Math.max(price - platform - organizer, 0);
    const photographersBps = Math.max(
        10000 - platformFeeBps - organizerFeeBps,
        0,
    );

    const parts = [
        {
            key: 'photographers',
            label: 'Fotógrafos',
            bps: photographersBps,
            amount: photographers,
            swatch: 'bg-primary',
        },
        {
            key: 'organizer',
            label: 'Organizador',
            bps: organizerFeeBps,
            amount: organizer,
            swatch: 'bg-muted-foreground',
        },
        {
            key: 'platform',
            label: 'Plataforma',
            bps: platformFeeBps,
            amount: platform,
            swatch: 'bg-foreground',
        },
    ];

    return (
        <figure className={cn('grid gap-3', className)}>
            <div
                aria-hidden
                className="flex h-2 overflow-hidden rounded-full bg-muted"
            >
                {parts.map((part) => (
                    <span
                        key={part.key}
                        className={part.swatch}
                        style={{ width: `${part.bps / 100}%` }}
                    />
                ))}
            </div>
            <dl className="grid gap-2 text-sm">
                {parts.map((part) => (
                    <div
                        key={part.key}
                        className="flex items-center justify-between gap-3"
                    >
                        <dt className="flex items-center gap-2">
                            <span
                                aria-hidden
                                className={cn(
                                    'size-2 rounded-full',
                                    part.swatch,
                                )}
                            />
                            {part.label}
                            <span className="font-mono text-muted-foreground tabular-nums">
                                {formatBps(part.bps)}
                            </span>
                        </dt>
                        <dd className="font-mono tabular-nums">
                            {formatCop(part.amount)}
                        </dd>
                    </div>
                ))}
            </dl>
            <figcaption className="text-sm text-muted-foreground">
                Ejemplo con una venta de {formatCop(price)}, antes de la
                comisión de la pasarela de pagos, que se descuenta primero.
            </figcaption>
        </figure>
    );
}
