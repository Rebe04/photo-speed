import { formatCop } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { EventSalesFigures } from '@/types';

/**
 * Lo cobrado en un evento y cómo se repartió (tarea 1.18b): la pasarela,
 * la plataforma, el organizador, los fotógrafos y los paquetes que todavía
 * no se reparten. Las cifras van en mono tabular.
 */
export function SalesFigures({
    sales,
    className,
}: {
    sales: EventSalesFigures;
    className?: string;
}) {
    const rows = [
        { label: 'Pasarela de pagos', value: sales.gateway },
        { label: 'Plataforma', value: sales.platform },
        { label: 'Organizador', value: sales.organizer },
        { label: 'Fotógrafos', value: sales.photographers },
        {
            label: 'Paquetes sin repartir',
            value: sales.unassigned,
            hint: 'Se reparten entre sus fotógrafos al cerrar la subida.',
        },
    ];

    return (
        <dl
            className={cn(
                'grid gap-2 rounded-lg border bg-card p-4 text-sm',
                className,
            )}
        >
            <div className="flex items-baseline justify-between gap-4">
                <dt className="font-medium">
                    Cobrado{' '}
                    <span className="text-exif font-normal text-muted-foreground">
                        {sales.orders === 1
                            ? '1 orden'
                            : `${sales.orders} órdenes`}
                    </span>
                </dt>
                <dd className="text-figure text-lg font-medium">
                    {formatCop(sales.collected)}
                </dd>
            </div>
            {rows.map((row) => (
                <div
                    key={row.label}
                    className="flex items-baseline justify-between gap-4"
                >
                    <dt className="text-muted-foreground">
                        {row.label}
                        {row.hint && row.value !== 0 && (
                            <span className="block text-xs">{row.hint}</span>
                        )}
                    </dt>
                    <dd className="text-figure">{formatCop(row.value)}</dd>
                </div>
            ))}
        </dl>
    );
}
