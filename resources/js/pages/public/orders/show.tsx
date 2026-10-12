import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';
import OrderPaymentController from '@/actions/App/Http/Controllers/Orders/OrderPaymentController';
import { OrderLines } from '@/components/public/order-lines';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { formatCop, formatDateTime } from '@/lib/format';
import events from '@/routes/events';
import type { PublicEvent } from '@/types/media';
import type { Order } from '@/types/orders';

type OrderPageProps = {
    event: PublicEvent;
    order: Order;
};

/** Cada cuánto se pregunta, mientras el banco aprueba el pago. */
const POLL_MS = 4000;

/** El último intento terminó sin cobrar. */
const REFUSED = ['declined', 'voided', 'error'];

/**
 * La orden (OrderController@show, tareas 1.13 y 1.14): lo que se compró,
 * con el precio que quedó fijo al crearla, y su pago. «Pagar» lleva a la
 * página de la pasarela, que vuelve aquí. Mientras el banco aprueba (un PSE,
 * un Nequi), la página se actualiza sola.
 */
export default function OrderPage({ event, order }: OrderPageProps) {
    const { start, stop } = usePoll(
        POLL_MS,
        { only: ['order'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (order.paymentInProgress) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [order.paymentInProgress, start, stop]);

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

                <OrderStatusNotice order={order} />

                <OrderLines lines={order.lines} total={order.subtotal} />

                {order.canPay && (
                    <Form
                        {...OrderPaymentController.form(order.id)}
                        options={{ preserveScroll: true }}
                        className="flex flex-col gap-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                {errors.payment && (
                                    <StatusNotice
                                        tone="warning"
                                        title="No pudimos empezar el pago"
                                    >
                                        {errors.payment}
                                    </StatusNotice>
                                )}

                                <Button
                                    type="submit"
                                    size="lg"
                                    className="h-12 text-base"
                                    disabled={processing}
                                >
                                    {processing && (
                                        <LoaderCircle className="animate-spin" />
                                    )}
                                    Pagar {formatCop(order.subtotal)}
                                </Button>
                                <p className="text-sm text-muted-foreground">
                                    Pagas con Nequi, PSE, tarjeta o botón
                                    Bancolombia en la página de nuestra pasarela
                                    de pagos, y vuelves aquí.
                                </p>
                            </>
                        )}
                    </Form>
                )}

                {order.status === 'expired' && !order.paymentInProgress && (
                    <Button
                        asChild
                        size="lg"
                        variant="outline"
                        className="h-12 text-base"
                    >
                        <Link href={events.show(event.slug)}>
                            Volver al evento
                        </Link>
                    </Button>
                )}
            </div>
        </>
    );
}

/**
 * El estado de la orden y de su pago, con lo que puede hacer el comprador.
 */
function OrderStatusNotice({ order }: { order: Order }) {
    const email = <span className="text-foreground">{order.buyerEmail}</span>;

    if (order.status === 'paid') {
        return (
            <StatusNotice tone="success" title="Pagada">
                Recibimos tu pago. Tus fotos llegan a {email}.
            </StatusNotice>
        );
    }

    if (order.chargedUnpaid) {
        return (
            <StatusNotice tone="warning" title="Revisamos tu pago">
                Recibimos un pago que no coincide con esta orden. No pagues otra
                vez: te escribimos a {email} para resolverlo.
            </StatusNotice>
        );
    }

    if (order.paymentInProgress) {
        return (
            <StatusNotice tone="warning" title="Estamos confirmando tu pago">
                Tu banco todavía no lo confirma. Si te llegó una notificación de
                Nequi o de tu banco, apruébala. Esta página se actualiza sola:
                no pagues otra vez.
            </StatusNotice>
        );
    }

    if (order.status === 'expired') {
        return (
            <StatusNotice tone="warning" title="La orden venció">
                Pasó el plazo para pagarla. Si todavía quieres tus fotos, arma
                tu carrito de nuevo en el evento.
            </StatusNotice>
        );
    }

    if (order.status === 'refunded') {
        return (
            <StatusNotice tone="warning" title="Devuelta">
                Te devolvimos lo que pagaste por esta orden.
            </StatusNotice>
        );
    }

    if (order.status !== 'pending') {
        return (
            <StatusNotice tone="warning" title="Sin pago">
                Esta orden ya no se puede pagar.
            </StatusNotice>
        );
    }

    if (order.lastPayment && REFUSED.includes(order.lastPayment.status)) {
        return (
            <StatusNotice tone="error" title="El pago no se aprobó">
                Tu banco o la pasarela lo rechazó y no se te cobró. Puedes
                intentarlo de nuevo, con el mismo medio o con otro.
            </StatusNotice>
        );
    }

    return (
        <StatusNotice tone="warning" title="Pendiente de pago">
            Cuando pagues, tus fotos llegan a {email}. Puedes pagarla hasta el{' '}
            {formatDateTime(order.expiresAt)}.
        </StatusNotice>
    );
}
