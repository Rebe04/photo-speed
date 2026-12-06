import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { EventStatusBadge } from '@/components/event-status-badge';
import { EventTabs } from '@/components/event-tabs';
import { OrderDelivery } from '@/components/sales/order-delivery';
import type { OrderDeliveryData } from '@/components/sales/order-delivery';
import { formatDateTime } from '@/lib/format';
import { edit, index } from '@/routes/organizer/events';
import { show } from '@/routes/organizer/events/orders';
import { index as salesIndex } from '@/routes/organizer/events/sales';
import type { EventStatus } from '@/types/events';

type EventOrderProps = {
    event: {
        id: number;
        name: string;
        status: EventStatus;
        usesBibs: boolean;
        sponsored: boolean;
    };
    order: { id: number; paidAt: string | null };
    delivery: OrderDeliveryData;
};

/**
 * Una orden pagada del evento que el organizador abrió con su número y el
 * correo del comprador (GetOrganizerOrder, tarea 1.30), para entregarle sus
 * fotos por otro medio, como WhatsApp. No dice quién compró ni cuánto pagó
 * (§12, decisión 22).
 */
export default function EventOrder({
    event,
    order,
    delivery,
}: EventOrderProps) {
    return (
        <>
            <Head title={`Orden ${order.id} · ${event.name}`} />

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
                    usesBibs={event.usesBibs}
                    sponsored={event.sponsored}
                />

                <div className="grid gap-1">
                    <Link
                        href={salesIndex(event.id)}
                        className="inline-flex items-center gap-1.5 text-sm text-muted-foreground underline-offset-4 hover:underline"
                    >
                        <ArrowLeft aria-hidden className="size-4" />
                        Ventas
                    </Link>
                    <p className="text-lg font-medium">Orden {order.id}</p>
                    {order.paidAt && (
                        <p className="text-sm text-muted-foreground">
                            Pagada el {formatDateTime(order.paidAt)}
                        </p>
                    )}
                </div>

                <OrderDelivery delivery={delivery} />
            </div>
        </>
    );
}

EventOrder.layout = (props: EventOrderProps) => ({
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        {
            title: props.event.name,
            // Un evento cancelado (1.41) ya no se edita.
            href:
                props.event.status === 'cancelled'
                    ? salesIndex(props.event.id)
                    : edit(props.event.id),
        },
        { title: 'Ventas', href: salesIndex(props.event.id) },
        {
            title: `Orden ${props.order.id}`,
            href: show({ event: props.event.id, order: props.order.id }),
        },
    ],
});
