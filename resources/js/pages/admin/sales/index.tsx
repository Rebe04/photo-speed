import { Head, Link } from '@inertiajs/react';
import { ChevronRight, ReceiptText, Undo2 } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatCop, formatShortDate } from '@/lib/format';
import { index as refunds } from '@/routes/admin/refunds';
import { index } from '@/routes/admin/sales';
import { show as salesEvent } from '@/routes/admin/sales/events';
import type { EventSalesFigures, FinancePagination, SalesEvent } from '@/types';

type SalesProps = {
    events: (SalesEvent & {
        lastPaidAt: string | null;
        sales: EventSalesFigures;
    })[];
    /** Pagos sobrantes que falta devolver, de todos los eventos. */
    pendingRefunds: number;
    pagination: FinancePagination;
};

/**
 * Ventas por evento del admin (GetSalesEvents, tarea 1.18b): los eventos
 * con órdenes pagadas, el de la venta más reciente primero. Cada uno lleva a
 * sus órdenes, con el comprador y el reparto.
 */
export default function Sales({
    events,
    pendingRefunds,
    pagination,
}: SalesProps) {
    return (
        <>
            <Head title="Ventas" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div className="grid gap-2">
                        <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                            Ventas
                        </h1>
                        <p className="max-w-prose text-muted-foreground">
                            Lo vendido en cada evento, con cada orden, su
                            comprador y cómo se repartió.
                        </p>
                    </div>
                    <Button asChild variant="outline" className="h-11 sm:h-9">
                        <Link href={refunds()}>
                            <Undo2 />
                            Devoluciones
                            {pendingRefunds > 0 && (
                                <span className="text-exif text-warning-foreground">
                                    {pendingRefunds}
                                </span>
                            )}
                        </Link>
                    </Button>
                </header>

                {events.length === 0 ? (
                    <EmptyState
                        icon={ReceiptText}
                        title="Todavía no hay ventas"
                        description="Cuando se pague la primera orden, aquí vas a ver su evento."
                    />
                ) : (
                    <ul className="grid gap-3">
                        {events.map((event) => (
                            <li key={event.id}>
                                <Link
                                    href={salesEvent(event.id)}
                                    className="flex items-center gap-4 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:bg-accent"
                                >
                                    <div className="grid min-w-0 flex-1 gap-1">
                                        <p className="truncate font-medium">
                                            {event.name}
                                        </p>
                                        <p className="truncate text-sm text-muted-foreground">
                                            {[
                                                formatShortDate(event.date),
                                                event.city,
                                                event.organizer,
                                            ].join(' · ')}
                                        </p>
                                        {event.sales.pendingRefunds > 0 && (
                                            <Badge
                                                variant="outline"
                                                className="gap-1.5"
                                            >
                                                <Undo2
                                                    aria-hidden
                                                    className="text-warning-foreground"
                                                />
                                                {event.sales.pendingRefunds ===
                                                1
                                                    ? '1 pago por devolver'
                                                    : `${event.sales.pendingRefunds} pagos por devolver`}
                                            </Badge>
                                        )}
                                    </div>
                                    <div className="grid justify-items-end gap-0.5 text-right">
                                        <p className="text-figure text-xl font-medium">
                                            {formatCop(event.sales.collected)}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {event.sales.orders === 1
                                                ? '1 orden'
                                                : `${event.sales.orders} órdenes`}
                                        </p>
                                    </div>
                                    <ChevronRight
                                        aria-hidden
                                        className="size-4 shrink-0 text-muted-foreground"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {pagination.lastPage > 1 && (
                    <nav aria-label="Páginas" className="flex gap-2">
                        {pagination.prevUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                <Link href={pagination.prevUrl}>Anterior</Link>
                            </Button>
                        )}
                        {pagination.nextUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                <Link href={pagination.nextUrl}>Siguiente</Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

Sales.layout = {
    breadcrumbs: [{ title: 'Ventas', href: index() }],
};
