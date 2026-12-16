import { Form, Head, Link, router } from '@inertiajs/react';
import { ArrowRightLeft, CircleCheck, Mail, PencilLine } from 'lucide-react';
import { useState } from 'react';
import OrderSupportController from '@/actions/App/Http/Controllers/Admin/OrderSupportController';
import { LedgerStateBadge } from '@/components/finances/ledger-state-badge';
import { SurplusPaymentCard } from '@/components/finances/surplus-payment-card';
import InputError from '@/components/input-error';
import { PhotoLightbox } from '@/components/photo/photo-lightbox';
import { OrderDelivery } from '@/components/sales/order-delivery';
import type { OrderDeliveryData } from '@/components/sales/order-delivery';
import { LastDownloadDetail } from '@/components/sales/order-downloads';
import type { OrderDownloads } from '@/components/sales/order-downloads';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatCop, formatDateTime, formatShortDate } from '@/lib/format';
import { show as beneficiary } from '@/routes/admin/finances/beneficiaries';
import { show } from '@/routes/admin/orders';
import { index as sales } from '@/routes/admin/sales';
import { show as salesEvent } from '@/routes/admin/sales/events';
import type { LedgerEntryState, SalesEvent, SurplusPayment } from '@/types';
import type { EventPhoto } from '@/types/media';
import type { OrderStatus, PaymentStatus } from '@/types/orders';

type ItemPhoto = {
    id: number;
    thumb: { src: string; width: number; height: number };
    /** El nombre del archivo en la cámara. */
    name: string;
    photographer: string;
    /** En grande, con marca de agua (1.30): verla no cuenta como descarga. */
    view: EventPhoto | null;
};

type OrderDetailProps = {
    event: SalesEvent;
    order: {
        id: number;
        status: OrderStatus;
        /** Lo que se cobró: los precios menos el descuento del cupón. */
        subtotal: number;
        /** El descuento del cupón sobre el total (§3.5, 1.27). */
        discount: number;
        coupon: {
            code: string;
            /** Quién pone el descuento: «De la plataforma» o «Compartido especial». */
            funding: string;
            campaign: string | null;
        } | null;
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
        /** Ya entró con un enlace al correo: le llega. */
        emailVerified: boolean;
        phone: string | null;
    };
    /** Soporte de la orden (OrderSupportController, 1.26). */
    support: OrderSupport;
    /** Las fotos para entregar por otro medio (1.30); null si no está pagada. */
    delivery: OrderDeliveryData | null;
    /** Qué descargó el comprador y cuándo (GetAdminOrder::downloads). */
    downloads: OrderDownloads;
    items: {
        id: number;
        type: 'photo' | 'package';
        price: number;
        /** Su parte del descuento del cupón, según su precio (§3.5). */
        discount: number;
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

type OrderSupport = {
    canResendPurchase: boolean;
    /** Solo el superadmin, si la cuenta nunca verificó su correo. */
    canChangeEmail: boolean;
};

/**
 * Cuando el correo de compra no le llegó al comprador (1.26): reenviarlo, o
 * corregir el correo si estaba mal escrito.
 */
function BuyerSupport({
    orderId,
    email,
    emailVerified,
    support,
}: {
    orderId: number;
    email: string;
    emailVerified: boolean;
    support: OrderSupport;
}) {
    const [resending, setResending] = useState(false);
    const [editing, setEditing] = useState(false);

    if (!support.canResendPurchase && !support.canChangeEmail) {
        return null;
    }

    return (
        <div className="grid gap-3 rounded-lg border p-4">
            <p className="text-sm text-muted-foreground">
                {emailVerified
                    ? 'El comprador ya entró con un enlace a su correo: le llegan.'
                    : 'El comprador nunca entró con un enlace a su correo. Si el correo de compra rebotó, puede estar mal escrito.'}
            </p>
            <div className="flex flex-wrap gap-2">
                {support.canResendPurchase && (
                    <Button
                        type="button"
                        variant="outline"
                        disabled={resending}
                        className="h-11 sm:h-9"
                        onClick={() => {
                            setResending(true);
                            router.post(
                                OrderSupportController.resendPurchase.url(
                                    orderId,
                                ),
                                {},
                                {
                                    preserveScroll: true,
                                    onFinish: () => setResending(false),
                                },
                            );
                        }}
                    >
                        {resending ? <Spinner /> : <Mail aria-hidden />}
                        Reenviar correo de compra
                    </Button>
                )}
                {support.canChangeEmail && (
                    <Button
                        type="button"
                        variant="outline"
                        className="h-11 sm:h-9"
                        onClick={() => setEditing(true)}
                    >
                        <PencilLine aria-hidden />
                        Corregir correo
                    </Button>
                )}
            </div>
            {support.canChangeEmail && (
                <ChangeEmailDialog
                    orderId={orderId}
                    email={email}
                    open={editing}
                    onOpenChange={setEditing}
                />
            )}
        </div>
    );
}

/**
 * El correo corregido reemplaza al de la cuenta (ChangeBuyerEmail). Si ya es
 * de otra cuenta, ofrece pasarle la compra a esa cuenta (MoveOrderToAccount,
 * 1.45).
 */
function ChangeEmailDialog({
    orderId,
    email,
    open,
    onOpenChange,
}: {
    orderId: number;
    email: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>Corregir el correo</DialogTitle>
                <DialogDescription>
                    Para un correo mal escrito al pagar. Confírmalo con el
                    comprador: el correo nuevo reemplaza al de su cuenta, le
                    llega el correo de compra y los enlaces enviados al correo
                    anterior dejan de servir.
                </DialogDescription>
                <ChangeEmailForm
                    orderId={orderId}
                    email={email}
                    onDone={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

/** Dentro del diálogo: al cerrarlo, vuelve a empezar. */
function ChangeEmailForm({
    orderId,
    email,
    onDone,
}: {
    orderId: number;
    email: string;
    onDone: () => void;
}) {
    const [typed, setTyped] = useState(email);
    /** La otra cuenta con ese correo, que puede recibir la compra. */
    const [existing, setExisting] = useState<{
        email: string;
        name: string;
    } | null>(null);
    const [moving, setMoving] = useState(false);
    const [moveError, setMoveError] = useState<string | undefined>();

    return (
        <Form
            {...OrderSupportController.changeBuyerEmail.form(orderId)}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            onError={(errors) =>
                setExisting(
                    errors.existingAccount
                        ? { email: typed, name: errors.existingAccount }
                        : null,
                )
            }
            className="grid gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="buyer-email">Correo correcto</Label>
                        <Input
                            id="buyer-email"
                            name="email"
                            type="email"
                            inputMode="email"
                            autoComplete="off"
                            required
                            maxLength={255}
                            value={typed}
                            onChange={(event) => {
                                setTyped(event.target.value);
                                setExisting(null);
                                setMoveError(undefined);
                            }}
                            aria-invalid={errors.email ? true : undefined}
                        />
                        <InputError message={errors.email} />
                    </div>
                    {existing && (
                        <div className="grid gap-3 rounded-lg border bg-muted/40 p-3 text-sm">
                            <p>
                                {existing.email} es la cuenta de{' '}
                                <span className="font-medium">
                                    {existing.name}
                                </span>
                                . Si es la misma persona, pásale esta compra: la
                                verá en «Mis compras» y le llegará el correo de
                                compra.
                            </p>
                            <p className="text-muted-foreground">
                                Antes, confirma con el comprador el valor y la
                                fecha del pago.
                            </p>
                            <InputError message={moveError} />
                            <Button
                                type="button"
                                disabled={moving}
                                className="h-11 sm:h-9 sm:justify-self-start"
                                onClick={() => {
                                    setMoving(true);
                                    router.post(
                                        OrderSupportController.moveToAccount.url(
                                            orderId,
                                        ),
                                        { email: existing.email },
                                        {
                                            preserveScroll: true,
                                            onSuccess: onDone,
                                            onError: (moveErrors) =>
                                                setMoveError(moveErrors.email),
                                            onFinish: () => setMoving(false),
                                        },
                                    );
                                }}
                            >
                                {moving ? (
                                    <Spinner />
                                ) : (
                                    <ArrowRightLeft aria-hidden />
                                )}
                                Pasar la compra a esa cuenta
                            </Button>
                        </div>
                    )}
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-11 sm:h-9"
                        >
                            {processing && <Spinner />}
                            Corregir y reenviar
                        </Button>
                    </DialogFooter>
                </>
            )}
        </Form>
    );
}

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
    support,
    items,
    delivery,
    downloads,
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
                                <dt className="text-muted-foreground">
                                    Última descarga
                                </dt>
                                <dd>
                                    <LastDownloadDetail
                                        downloads={downloads}
                                        photoCount={
                                            delivery?.ready
                                                ? delivery.photos.length
                                                : null
                                        }
                                    />
                                </dd>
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
                        {order.coupon && (
                            <>
                                <dt className="text-muted-foreground">Cupón</dt>
                                <dd>
                                    <span className="font-mono">
                                        {order.coupon.code}
                                    </span>{' '}
                                    · {order.coupon.funding}
                                    {order.coupon.campaign &&
                                        ` · ${order.coupon.campaign}`}
                                    :{' '}
                                    <span className="text-figure">
                                        −{formatCop(order.discount)}
                                    </span>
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
                    <BuyerSupport
                        orderId={order.id}
                        email={buyer.email}
                        emailVerified={buyer.emailVerified}
                        support={support}
                    />
                </section>

                {delivery && (
                    <OrderDelivery
                        delivery={delivery}
                        downloads={downloads.photos}
                    />
                )}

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
                <p className="text-right">
                    <span className="text-figure font-medium">
                        {formatCop(item.price)}
                    </span>
                    {item.discount > 0 && (
                        <span className="block text-xs text-muted-foreground">
                            Cupón −{formatCop(item.discount)}
                        </span>
                    )}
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

/** Las fotos de un ítem; al tocarlas se ven en grande, con marca de agua (1.30). */
function PhotoList({ photos }: { photos: ItemPhoto[] }) {
    const [open, setOpen] = useState<number | null>(null);
    const views = photos.flatMap((photo) => (photo.view ? [photo.view] : []));

    return (
        <>
            <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                {photos.map((photo) => {
                    const thumb = (
                        <img
                            src={photo.thumb.src}
                            width={photo.thumb.width}
                            height={photo.thumb.height}
                            alt={`${photo.name}, de ${photo.photographer}`}
                            loading="lazy"
                            className="aspect-square w-full rounded-md object-cover"
                        />
                    );

                    return (
                        <li key={photo.id} className="grid gap-1">
                            {photo.view ? (
                                <button
                                    type="button"
                                    data-photo-id={photo.id}
                                    onClick={() =>
                                        setOpen(
                                            views.findIndex(
                                                (view) => view.id === photo.id,
                                            ),
                                        )
                                    }
                                    aria-label={`Ver en grande ${photo.name}`}
                                    className="block rounded-md focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                >
                                    {thumb}
                                </button>
                            ) : (
                                thumb
                            )}
                            <p className="truncate text-exif text-muted-foreground">
                                {photo.photographer}
                            </p>
                        </li>
                    );
                })}
            </ul>
            <PhotoLightbox
                photos={views}
                index={open}
                onIndexChange={setOpen}
                onClose={() => setOpen(null)}
            />
        </>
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
