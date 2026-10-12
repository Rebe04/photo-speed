import { Head } from '@inertiajs/react';
import { Camera } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { EventStatusBadge } from '@/components/event-status-badge';
import { EventTabs } from '@/components/event-tabs';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { PhotographerFiguresList } from '@/components/sales/photographer-figures-list';
import { StatusNotice } from '@/components/status-notice';
import { formatDeadline } from '@/lib/format';
import { cn } from '@/lib/utils';
import { edit, index } from '@/routes/organizer/events';
import { index as salesIndex } from '@/routes/organizer/events/sales';
import type { EventStatus } from '@/types/events';
import type { Balances, PhotographerFigures } from '@/types/sales';

type EventSalesProps = {
    event: { id: number; name: string; status: EventStatus };
    /** ISO 8601; null sin reglas. */
    uploadClosesAt: string | null;
    /** Con nombre, sin lo que gana cada uno (§12, decisión 22). */
    photographers: PhotographerFigures[];
    totals: { uploaded: number; sold: number };
    /** Su comisión en el evento, en pesos enteros. */
    commission: Balances & { total: number };
};

/**
 * Ventas del evento para su organizador (GetEventSales, tarea 1.17): qué
 * fotógrafos tiene, cuántas fotos subió y vendió cada uno, y su comisión.
 * No ve lo que gana cada fotógrafo ni quién compró.
 */
export default function EventSales({
    event,
    uploadClosesAt,
    photographers,
    totals,
    commission,
}: EventSalesProps) {
    const uploadOpen =
        uploadClosesAt !== null && new Date(uploadClosesAt) > new Date();

    return (
        <>
            <Head title={`Ventas · ${event.name}`} />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-3">
                    <EventStatusBadge status={event.status} />
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {event.name}
                    </h1>
                </header>

                <EventTabs
                    eventId={event.id}
                    current="sales"
                    status={event.status}
                />

                <section aria-labelledby="commission" className="grid gap-3">
                    <h2 id="commission" className="font-medium">
                        Tu comisión
                    </h2>
                    <div className="grid grid-cols-2 rounded-lg border bg-card sm:grid-cols-4">
                        <Figure label="Total" value={commission.total} />
                        <Figure
                            label="Pendiente"
                            value={commission.pending}
                            className="border-l"
                        />
                        <Figure
                            label="Disponible"
                            value={commission.available}
                            className="border-t sm:border-t-0 sm:border-l"
                        />
                        <Figure
                            label="Pagado"
                            value={commission.paid}
                            className="border-t border-l sm:border-t-0"
                        />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Tu parte de cada venta queda pendiente unos días después
                        del pago y luego queda disponible para pagarte.
                    </p>
                </section>

                <section aria-labelledby="photographers" className="grid gap-3">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 id="photographers" className="font-medium">
                            Fotógrafos
                        </h2>
                        {photographers.length > 0 && (
                            <p className="text-sm text-muted-foreground">
                                <span className="text-figure">
                                    {formatFigure(totals.uploaded, 'thousands')}
                                </span>{' '}
                                subidas ·{' '}
                                <span className="text-figure">
                                    {formatFigure(totals.sold, 'thousands')}
                                </span>{' '}
                                vendidas
                            </p>
                        )}
                    </div>

                    {uploadOpen && uploadClosesAt && (
                        <StatusNotice
                            tone="warning"
                            title="Los paquetes aún no cuentan"
                        >
                            Los paquetes vendidos se reparten entre los
                            fotógrafos al cerrar la subida, el{' '}
                            {formatDeadline(uploadClosesAt)}. Hasta entonces las
                            fotos vendidas son solo las sueltas.
                        </StatusNotice>
                    )}

                    {photographers.length === 0 ? (
                        <EmptyState
                            icon={Camera}
                            title="Todavía no hay fotógrafos"
                            description="Cuando apruebes fotógrafos en el evento, aquí vas a ver cuántas fotos sube y vende cada uno."
                        />
                    ) : (
                        <PhotographerFiguresList rows={photographers} />
                    )}
                    <p className="text-sm text-muted-foreground">
                        Una foto cuenta como vendida cada vez que se vende
                        suelta o en un paquete. No ves lo que gana cada
                        fotógrafo ni quién compró.
                    </p>
                </section>
            </div>
        </>
    );
}

function Figure({
    label,
    value,
    className,
}: {
    label: string;
    value: number;
    className?: string;
}) {
    return (
        <div className={cn('p-4', className)}>
            <p className="text-exif text-muted-foreground">{label}</p>
            <p className="mt-1 text-xl">
                <NumberRoll value={value} format="cop" rollOnMount />
            </p>
        </div>
    );
}

EventSales.layout = (props: EventSalesProps) => ({
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        { title: props.event.name, href: edit(props.event.id) },
        { title: 'Ventas', href: salesIndex(props.event.id) },
    ],
});
