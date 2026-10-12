import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { OrderLines } from '@/components/public/order-lines';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import events from '@/routes/events';
import type { PublicEvent } from '@/types/media';
import type { Order, OrderStatus } from '@/types/orders';

type OrderPageProps = {
    event: PublicEvent;
    order: Order;
};

const statusTitles: Record<OrderStatus, string> = {
    pending: 'Pendiente de pago',
    paid: 'Pagada',
    failed: 'El pago no se hizo',
    refunded: 'Devuelta',
};

/**
 * La orden (OrderController@show, tarea 1.13): lo que se compró, con el
 * precio que quedó fijo al crearla, y su estado. El botón de pagar se
 * conecta con la pasarela en la 1.14.
 */
export default function OrderPage({ event, order }: OrderPageProps) {
    return (
        <>
            <Head title={`Orden ${order.id} · ${event.name}`} />

            <div className="mx-auto flex max-w-lg flex-col gap-6 px-4 pt-6 pb-16 lg:pt-10">
                <Link
                    href={events.show(event.slug)}
                    className="inline-flex h-11 items-center gap-2 self-start text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft aria-hidden className="size-4" />
                    {event.name}
                </Link>

                <header className="flex flex-col gap-2">
                    <p className="text-exif text-muted-foreground">
                        Orden {order.id}
                    </p>
                    <h1 className="font-display text-5xl leading-none font-extrabold uppercase font-stretch-semi-expanded">
                        Tu orden
                    </h1>
                </header>

                <StatusNotice
                    tone={order.status === 'paid' ? 'success' : 'warning'}
                    title={statusTitles[order.status]}
                >
                    {order.status === 'pending' && (
                        <>
                            Cuando pagues, tus fotos llegan a{' '}
                            <span className="text-foreground">
                                {order.buyerEmail}
                            </span>
                            .
                        </>
                    )}
                </StatusNotice>

                <OrderLines lines={order.lines} total={order.subtotal} />

                {order.status === 'pending' && (
                    <div className="flex flex-col gap-2">
                        <Button size="lg" className="h-12 text-base" disabled>
                            Pagar
                        </Button>
                        <p className="text-sm text-muted-foreground">
                            Muy pronto podrás pagar aquí.
                        </p>
                    </div>
                )}
            </div>
        </>
    );
}
