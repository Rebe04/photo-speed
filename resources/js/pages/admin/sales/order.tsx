import { Head, Link } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import { LedgerStateBadge } from '@/components/finances/ledger-state-badge';
import { SurplusPaymentCard } from '@/components/finances/surplus-payment-card';
import { Badge } from '@/components/ui/badge';
import { formatCop, formatDateTime, formatShortDate } from '@/lib/format';
import { show as beneficiary } from '@/routes/admin/finances/beneficiaries';
import { show } from '@/routes/admin/orders';
import { index as sales } from '@/routes/admin/sales';
import { show as salesEvent } from '@/routes/admin/sales/events';
import type { LedgerEntryState, SalesEvent, SurplusPayment } from '@/types';
import type { OrderStatus, PaymentStatus } from '@/types/orders';

type ItemPhoto = {
    id: number;
    thumb: { src: string; width: number; height: number };
    /** El nombre del archivo en la cámara. */
    name: string;
    photographer: string;
};

type OrderDetailProps = {
    event: SalesEvent;
    order: {
        id: number;
        status: OrderStatus;
        subtotal: number;
        gatewayFee: number | null;
        gatewayReference: string | null;
        createdAt: string | null;
        paidAt: string | null;
        /** El comprador la deshizo (retracto, 1.19c): sus partes del libro se borraron. */
        withdrawnAt: string | null;
    };
    buyer: {
        id: number;
        name: string;
        email: string;
        /** El correo con que se compró, si la cuenta lo cambió después. */
        orderEmail: string;
        phone: string | null;
    };
    items: {
        id: number;
        type: 'photo' | 'package';
        price: number;
        photo: ItemPhoto | null;
        bib: string | null;
        /** Paquete por cara: la persona y el dorsal que se le dio después. */
        person: { id: number; bib: string | null } | null;
        /** Paquete: las fotos que cubría al confirmar la orden (§3.3). */
        coveredPhotos: ItemPhoto[];
        settledAt: string | null;
        /** Paquete repartido: cuántas fotos aportó cada fotógrafo. */
        snapshot: { photographer: string; photos: number }[];
        entries: {
            id: number;
            role: 'platform' | 'organizer' | 'photographer';
            /** Vacío: la plataforma, o la parte de los fotógrafos sin repartir. */
            beneficiary: { id: number; name: string } | null;
            amount: number;
            state: LedgerEntryState;
            availableAt: string;
        }[];
    }[];
    payments: {
        id: number;
        reference: string;
        transactionId: string | null;
        status: PaymentStatus;
        method: string | null;
        amount: number;
        createdAt: string | null;
        /** Este intento pagó la orden. */
        paidOrder: boolean;
        surplus: (SurplusPayment & { canRefund: boolean }) | null;
    }[];
};

const orderStatuses: Record<OrderStatus, string> = {
    pending: 'Pendiente',
    paid: 'Pagada',
    failed: 'Fallida',
    refunded: 'Devuelta',
    expired: 'Vencida',
};

const paymentStatuses: Record<PaymentStatus, string> = {
    pending: 'Pendiente',
    approved: 'Aprobado',
    declined: 'Rechazado',
    voided: 'Anulado',
    error: 'Error',
    expired: 'Vencido',
};

/**
 * Una orden con todo el detalle, solo para el admin (GetAdminOrder, tarea
 * 1.18b, §12 decisión 22): quién compró, cada foto y paquete con sus fotos,
 * cómo se repartió cada ítem en el libro y los intentos de pago, con la
 * devolución de los sobrantes.
 */
export default function OrderDetail({
    event,
    order,
    buyer,
    items,
    payments,
}: OrderDetailProps) {
    return (
        <>
            <Head title={`Orden ${order.id}`} />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-2">
                    <p className="text-exif text-muted-foreground">
                        Orden {order.id}
                    </p>
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {buyer.name}
                    </h1>
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="outline">
                            {orderStatuses[order.status]}
                        </Badge>
                        <Link
                            href={salesEvent(event.id)}
                            className="text-sm underline-offset-4 hover:underline"
                        >
                            {event.name}
                        </Link>
                    </div>
                </header>

                <section aria-label="Comprador y pago" className="grid gap-3">
                    <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-lg border bg-card p-4 text-sm">
                        <dt className="text-muted-foreground">Correo</dt>
                        <dd className="min-w-0 truncate">{buyer.email}</dd>
                        {buyer.orderEmail !== buyer.email && (
                            <>
                                <dt className="text-muted-foreground">
                                    Compró con
                                </dt>
                                <dd className="min-w-0 truncate">
                                    {buyer.orderEmail}
                                </dd>
                            </>
                        )}
                        <dt className="text-muted-foreground">Celular</dt>
                        <dd>{buyer.phone ?? '—'}</dd>
                        {order.createdAt && (
                            <>
                                <dt className="text-muted-foreground">
                                    Creada
                                </dt>
                                <dd>{formatDateTime(order.createdAt)}</dd>
                            </>
                        )}
                        {order.paidAt && (
                            <>
                                <dt className="text-muted-foreground">
                                    Pagada
                                </dt>
                                <dd>{formatDateTime(order.paidAt)}</dd>
                            </>
                        )}
                        {order.withdrawnAt && (
                            <>
                                <dt className="text-muted-foreground">
                                    Retracto
                                </dt>
                                <dd>
                                    {formatDateTime(order.withdrawnAt)}: sus
                                    partes del libro se anularon y se le
                                    devuelve todo.
                                </dd>
                            </>
                        )}
                        <dt className="text-muted-foreground">Total</dt>
                        <dd className="text-figure font-medium">
                            {formatCop(order.subtotal)}
                        </dd>
                        {order.gatewayFee !== null && (
                            <>
                                <dt className="text-muted-foreground">
                                    Pasarela
                                </dt>
                                <dd className="text-figure">
                                    {formatCop(order.gatewayFee)}
                                </dd>
                            </>
                        )}
                    </dl>
                </section>

                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">Lo que compró</h2>
                    <ul className="grid gap-3">
                        {items.map((item) => (
                            <li key={item.id}>
                                <ItemCard item={item} />
                            </li>
                        ))}
                    </ul>
                </section>

                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">Intentos de pago</h2>
                    {payments.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nunca se empezó a pagar.
                        </p>
                    ) : (
                        <ul className="grid gap-3">
                            {payments.map((payment) => (
                                <li key={payment.id}>
                                    {payment.surplus ? (
                                        <SurplusPaymentCard
                                            payment={payment.surplus}
                                            canRefund={
                                                payment.surplus.canRefund
                                            }
                                        />
                                    ) : (
                                        <PaymentRow payment={payment} />
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

const roleLabels = {
    platform: 'Plataforma',
    organizer: 'Organizador',
    photographer: 'Fotógrafo',
} as const;

function ItemCard({ item }: { item: OrderDetailProps['items'][number] }) {
    const title =
        item.type === 'photo'
            ? 'Foto suelta'
            : item.bib
              ? `Paquete del dorsal ${item.bib}`
              : `Paquete por cara${item.person?.bib ? ` (hoy dorsal ${item.person.bib})` : ''}`;

    return (
        <div className="grid gap-4 rounded-lg border bg-card p-4">
            <div className="flex items-baseline justify-between gap-4">
                <p className="font-medium">{title}</p>
                <p className="text-figure font-medium">
                    {formatCop(item.price)}
                </p>
            </div>

            {item.photo && <PhotoList photos={[item.photo]} />}

            {item.type === 'package' && (
                <div className="grid gap-2">
                    <p className="text-sm text-muted-foreground">
                        {item.coveredPhotos.length === 1
                            ? 'Cubría 1 foto al confirmar la orden.'
                            : `Cubría ${item.coveredPhotos.length} fotos al confirmar la orden.`}
                    </p>
                    {item.coveredPhotos.length > 0 && (
                        <PhotoList photos={item.coveredPhotos} />
                    )}
                    <p className="text-sm text-muted-foreground">
                        {item.settledAt
                            ? `Repartido el ${formatShortDate(item.settledAt)}: ${item.snapshot
                                  .map(
                                      (part) =>
                                          `${part.photographer}, ${part.photos === 1 ? '1 foto' : `${part.photos} fotos`}`,
                                  )
                                  .join(' · ')}.`
                            : 'Se reparte entre sus fotógrafos al cerrar la subida.'}
                    </p>
                </div>
            )}

            {item.entries.length > 0 && (
                <ul className="grid divide-y rounded-md border text-sm">
                    {item.entries.map((entry) => (
                        <li
                            key={entry.id}
                            className="flex flex-wrap items-center justify-between gap-2 p-3"
                        >
                            <div className="grid min-w-0 gap-0.5">
                                <p className="text-muted-foreground">
                                    {roleLabels[entry.role]}
                                </p>
                                {entry.beneficiary ? (
                                    <Link
                                        href={beneficiary(entry.beneficiary.id)}
                                        className="truncate underline-offset-4 hover:underline"
                                    >
                                        {entry.beneficiary.name}
                                    </Link>
                                ) : (
                                    entry.role === 'photographer' && (
                                        <p>Sin repartir</p>
                                    )
                                )}
                            </div>
                            <div className="flex items-center gap-3">
                                <LedgerStateBadge state={entry.state} />
                                <p className="text-figure">
                                    {formatCop(entry.amount)}
                                </p>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function PhotoList({ photos }: { photos: ItemPhoto[] }) {
    return (
        <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4">
            {photos.map((photo) => (
                <li key={photo.id} className="grid gap-1">
                    <img
                        src={photo.thumb.src}
                        width={photo.thumb.width}
                        height={photo.thumb.height}
                        alt={`${photo.name}, de ${photo.photographer}`}
                        loading="lazy"
                        className="aspect-square w-full rounded-md object-cover"
                    />
                    <p className="truncate text-exif text-muted-foreground">
                        {photo.photographer}
                    </p>
                </li>
            ))}
        </ul>
    );
}

function PaymentRow({
    payment,
}: {
    payment: OrderDetailProps['payments'][number];
}) {
    return (
        <div className="grid gap-1 rounded-lg border bg-card p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-medium">
                    {paymentStatuses[payment.status]}
                    {payment.method && ` · ${payment.method}`}
                </p>
                <p className="text-figure">{formatCop(payment.amount)}</p>
            </div>
            <p className="truncate text-exif text-muted-foreground">
                Ref. {payment.reference}
                {payment.transactionId && ` · ${payment.transactionId}`}
            </p>
            {payment.createdAt && (
                <p className="text-muted-foreground">
                    {formatDateTime(payment.createdAt)}
                </p>
            )}
            {payment.paidOrder && (
                <p className="flex items-center gap-2 text-success-foreground">
                    <CircleCheck aria-hidden className="size-4 shrink-0" />
                    Este pago pagó la orden.
                </p>
            )}
        </div>
    );
}

OrderDetail.layout = (props: OrderDetailProps) => ({
    breadcrumbs: [
        { title: 'Ventas', href: sales() },
        { title: props.event.name, href: salesEvent(props.event.id) },
        { title: `Orden ${props.order.id}`, href: show(props.order.id) },
    ],
});
