import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';
import OrderPaymentController from '@/actions/App/Http/Controllers/Orders/OrderPaymentController';
import { InAppBrowserNotice } from '@/components/public/in-app-browser-notice';
import { OrderLines } from '@/components/public/order-lines';
import { OrderWithdrawal } from '@/components/public/order-withdrawal';
import { PurchasedPackages } from '@/components/public/purchased-packages';
import { PurchasedPhotoGrid } from '@/components/public/purchased-photo-grid';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { formatCop, formatDateTime, formatShortDate } from '@/lib/format';
import { useInAppBrowser } from '@/lib/in-app-browser';
import events from '@/routes/events';
import { show as purchasedEvent } from '@/routes/purchases';
import type { PublicEvent } from '@/types/media';
import type { Order } from '@/types/orders';
import type { Purchase } from '@/types/purchases';

/** Lo que se descarga de la orden pagada (GetOrder, tarea 1.16). */
type OrderPurchase = Purchase & {
    /** Sus derechos ya se crearon: llegan de la cola segundos después del pago. */
    ready: boolean;
    /** Quien la mira tiene la sesión de la cuenta que compró. */
    isBuyer: boolean;
    /**
     * Desde el navegador de Facebook o Instagram, el enlace firmado que la
     * abre en Chrome o Safari (OrderHandoff, 1.29); null en los demás.
     */
    handoffUrl: string | null;
};

type OrderPageProps = {
    event: PublicEvent;
    order: Order;
    purchase: OrderPurchase | null;
};

/** Cada cuánto se pregunta, mientras el banco aprueba el pago. */
const POLL_MS = 4000;

/** El último intento terminó sin cobrar. */
const REFUSED = ['declined', 'voided', 'error'];

/**
 * La orden (OrderController@show, tareas 1.13 y 1.14): lo que se compró,
 * con el precio que quedó fijo al crearla, y su pago. «Pagar» lleva a la
 * página de la pasarela, que vuelve aquí. Mientras el banco aprueba (un PSE,
 * un Nequi), la página se actualiza sola. Ya pagada, deja descargar sus
 * fotos (1.16); mientras se preparan, también se actualiza sola. Al final,
 * discreto, el retracto mientras se pueda (1.19c).
 */
export default function OrderPage({ event, order, purchase }: OrderPageProps) {
    const preparing = purchase !== null && !purchase.ready;
    const browser = useInAppBrowser();
    const refundedUnpaid = order.chargedUnpaid && allRefunded(order);
    const { start, stop } = usePoll(
        POLL_MS,
        { only: ['order', 'purchase'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (order.paymentInProgress || preparing) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [order.paymentInProgress, preparing, start, stop]);

    return (
        <>
            <Head title={`Orden ${order.id} · ${event.name}`} />

            <div className="mx-auto flex max-w-lg flex-col gap-6 px-4 pt-6 pb-16 lg:pt-10">
                {order.eventCancelled ? (
                    // Un evento cancelado ya no tiene página (1.41).
                    <p className="inline-flex h-11 items-center self-start text-sm text-muted-foreground">
                        {event.name}
                    </p>
                ) : (
                    <Link
                        href={events.show(event.slug)}
                        className="inline-flex h-11 items-center gap-2 self-start text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft aria-hidden className="size-4" />
                        {event.name}
                    </Link>
                )}

                <header className="flex flex-col gap-2">
                    <p className="text-exif text-muted-foreground">
                        Orden {order.id}
                    </p>
                    <h1 className="font-display text-5xl leading-none font-extrabold uppercase font-stretch-semi-expanded">
                        Tu orden
                    </h1>
                </header>

                <OrderStatusNotice order={order} purchase={purchase} />

                {order.status === 'paid' &&
                    order.surplusPayments.map((surplus, index) => (
                        <ExtraPaymentNotice
                            key={index}
                            surplus={surplus}
                            email={order.buyerEmail}
                        />
                    ))}

                {purchase?.ready && (
                    <>
                        {/* Dentro de Facebook o Instagram, las fotos se
                            descargan en Chrome o Safari (1.29). */}
                        {browser && purchase.handoffUrl && (
                            <InAppBrowserNotice
                                browser={browser}
                                variant="order"
                                url={purchase.handoffUrl}
                            />
                        )}
                        <PurchasedPackages packages={purchase.packages} />
                        {purchase.photos.length > 0 && (
                            <PurchasedPhotoGrid
                                photos={purchase.photos}
                                downloadable={!purchase.handoffUrl}
                            />
                        )}
                        {purchase.isBuyer && (
                            <Button
                                asChild
                                variant="outline"
                                size="lg"
                                className="h-12 bg-transparent text-base"
                            >
                                <Link href={purchasedEvent(event.slug)}>
                                    Ver en Mis compras
                                </Link>
                            </Button>
                        )}
                    </>
                )}

                <OrderLines
                    lines={order.lines}
                    total={order.subtotal}
                    discount={order.discount}
                />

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

                {order.withdrawal && purchase?.ready && (
                    <OrderWithdrawal
                        orderId={order.id}
                        total={order.subtotal}
                        endsAt={order.withdrawal.endsAt}
                    />
                )}

                {(order.status === 'expired' ||
                    refundedUnpaid ||
                    order.withdrawn) &&
                    !order.paymentInProgress &&
                    !order.eventCancelled && (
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

/** Se cobró sin pagar la orden y ya se devolvió todo lo cobrado (1.18b). */
function allRefunded(order: Order): boolean {
    return (
        order.surplusPayments.length > 0 &&
        order.surplusPayments.every((surplus) => surplus.refundedAt !== null)
    );
}

/**
 * Un segundo pago de la orden ya pagada (dos pestañas): se devuelve a mano
 * y el comprador lo sabe aquí y por correo (1.18b).
 */
function ExtraPaymentNotice({
    surplus,
    email,
}: {
    surplus: Order['surplusPayments'][number];
    email: string;
}) {
    const amount = surplus.amount !== null && (
        <span className="text-figure">{formatCop(surplus.amount)}</span>
    );

    if (surplus.refundedAt) {
        return (
            <StatusNotice tone="success" title="Te devolvimos el pago repetido">
                Esta orden ya estaba pagada y recibimos otro pago
                {amount && <> de {amount}</>}. Te lo devolvimos el{' '}
                {formatShortDate(surplus.refundedAt)}.
            </StatusNotice>
        );
    }

    return (
        <StatusNotice tone="warning" title="Recibimos un pago repetido">
            Esta orden ya estaba pagada y recibimos otro pago
            {amount && <> de {amount}</>}. Te lo devolvemos y te escribimos a{' '}
            <span className="text-foreground">{email}</span> cuando esté hecho.
        </StatusNotice>
    );
}

/**
 * El estado de la orden y de su pago, con lo que puede hacer el comprador.
 */
function OrderStatusNotice({
    order,
    purchase,
}: {
    order: Order;
    purchase: OrderPurchase | null;
}) {
    const email = <span className="text-foreground">{order.buyerEmail}</span>;
    // Una orden gratis (cupón o evento patrocinado, 1.28) no tuvo pago.
    const free = order.subtotal === 0;
    const received = free ? 'Listo.' : 'Recibimos tu pago.';

    if (order.status === 'paid') {
        if (!purchase?.ready) {
            return (
                <StatusNotice tone="warning" title="Preparando tus fotos">
                    {received} En unos segundos tus fotos aparecen aquí para
                    descargar: esta página se actualiza sola.
                </StatusNotice>
            );
        }

        return (
            <StatusNotice tone="success" title={free ? 'Lista' : 'Pagada'}>
                {purchase.handoffUrl ? (
                    // Dentro de Facebook o Instagram se descarga en otro navegador (1.29).
                    <>
                        Tus fotos están listas. Ábrelas en tu navegador para
                        descargarlas, sin marca de agua.
                    </>
                ) : purchase.isBuyer ? (
                    <>
                        {received} Descarga tus fotos aquí, sin marca de agua.
                        Siempre las tienes en Mis compras.
                    </>
                ) : (
                    <>
                        {received} Descarga tus fotos aquí, sin marca de agua.
                        Te enviamos a {email} un enlace para volver a ellas
                        cuando quieras, en Mis compras.
                    </>
                )}
            </StatusNotice>
        );
    }

    if (order.chargedUnpaid && allRefunded(order)) {
        const last = order.surplusPayments[order.surplusPayments.length - 1];

        return (
            <StatusNotice tone="warning" title="Te devolvimos tu pago">
                Recibimos un pago que no coincidía con esta orden y te lo
                devolvimos
                {last.refundedAt && ` el ${formatShortDate(last.refundedAt)}`}.
                La orden no quedó pagada: si todavía quieres tus fotos, arma tu
                carrito de nuevo en el evento.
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

    if (order.withdrawn) {
        const amount = (
            <span className="text-figure">
                {formatCop(order.withdrawn.amount)}
            </span>
        );

        // Gratis con un cupón (§3.5): no se pagó nada.
        if (order.withdrawn.amount === 0) {
            return (
                <StatusNotice tone="warning" title="Deshiciste esta compra">
                    Era una orden gratis: no hay nada que devolver. Las fotos de
                    esta orden ya no están disponibles.
                </StatusNotice>
            );
        }

        return order.withdrawn.refundedAt ? (
            <StatusNotice tone="success" title="Te devolvimos tu pago">
                Deshiciste esta compra el {formatShortDate(order.withdrawn.at)}{' '}
                y te devolvimos {amount} el{' '}
                {formatShortDate(order.withdrawn.refundedAt)}.
            </StatusNotice>
        ) : (
            <StatusNotice tone="warning" title="Deshiciste esta compra">
                Te devolvemos {amount} por el mismo medio de pago, en máximo 30
                días, y te escribimos a {email} cuando esté hecho. Las fotos de
                esta orden ya no están disponibles.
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

    if (order.status === 'pending' && order.eventCancelled) {
        return (
            <StatusNotice tone="warning" title="El evento se canceló">
                Esta orden ya no se puede pagar y no se te cobró nada.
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
