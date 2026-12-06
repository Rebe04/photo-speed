import { Form, Head, Link, usePage } from '@inertiajs/react';
import {
    ChevronRight,
    HandCoins,
    ReceiptText,
    Search,
    Undo2,
    Upload,
    X,
} from 'lucide-react';
import PayoutController from '@/actions/App/Http/Controllers/Admin/PayoutController';
import { EmptyState } from '@/components/empty-state';
import { SalesFigures } from '@/components/finances/sales-figures';
import { StatusNotice } from '@/components/status-notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { OpenSalesCard } from '@/components/open-sales-card';
import type { SalesOpeningMode } from '@/components/open-sales-card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCop, formatDateTime, formatEventDate } from '@/lib/format';
import { create as uploadPhotos } from '@/routes/admin/events/photos';
import { show as adminOrder } from '@/routes/admin/orders';
import { index as sales } from '@/routes/admin/sales';
import { open as openSales, show } from '@/routes/admin/sales/events';
import type { EventSalesFigures, FinancePagination, SalesEvent } from '@/types';

type EventSalesProps = {
    event: SalesEvent;
    sales: EventSalesFigures;
    search: string;
    /** «Liquidar ahora» del evento: solo el superadmin la recibe (RunSettlement). */
    release: { uploadClosed: boolean; pending: number } | null;
    /** Subir fotos a nombre de un fotógrafo (1.38): solo el superadmin. */
    canUploadPhotos: boolean;
    /** «Abrir ventas» (1.33). */
    salesOpening: {
        mode: SalesOpeningMode;
        opensAt: string | null;
        opened: boolean;
        canOpen: boolean;
    };
    orders: {
        id: number;
        buyer: { name: string; email: string };
        paidAt: string | null;
        subtotal: number;
        photos: number;
        packages: number;
        /** Tiene un pago sobrante que falta devolver. */
        refundDue: boolean;
    }[];
    pagination: FinancePagination;
};

/**
 * Las ventas de un evento (GetEventOrders, tarea 1.18b): lo cobrado y su
 * reparto, y las órdenes pagadas con su comprador, la más reciente primero.
 * Se buscan por correo, nombre, número de orden o dorsal, por si alguien
 * escribe con un problema.
 */
export default function EventSales({
    event,
    sales: figures,
    search,
    release,
    canUploadPhotos,
    salesOpening,
    orders,
    pagination,
}: EventSalesProps) {
    return (
        <>
            <Head title={`Ventas · ${event.name}`} />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-2">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {event.name}
                    </h1>
                    <p className="text-muted-foreground">
                        {[formatEventDate(event.date), event.city].join(' · ')}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Organiza {event.organizer}
                    </p>
                    {canUploadPhotos && (
                        <Button
                            asChild
                            variant="outline"
                            className="mt-1 h-11 justify-self-start sm:h-9"
                        >
                            <Link href={uploadPhotos(event.id)}>
                                <Upload aria-hidden />
                                Subir fotos por un fotógrafo
                            </Link>
                        </Button>
                    )}
                </header>

                <SalesFigures sales={figures} />

                <OpenSalesCard
                    form={openSales.form(event.id)}
                    mode={salesOpening.mode}
                    opensAt={salesOpening.opensAt}
                    opened={salesOpening.opened}
                    canOpen={salesOpening.canOpen}
                />

                {release && <ReleaseNow eventId={event.id} release={release} />}

                <section className="grid gap-4">
                    <h2 className="text-lg font-semibold">Órdenes pagadas</h2>

                    <Form
                        {...show.form(event.id)}
                        className="flex max-w-md flex-col gap-2"
                    >
                        <Label htmlFor="order-search">
                            Correo, nombre, orden o dorsal
                        </Label>
                        <div className="flex gap-2">
                            <Input
                                // Se vacía al quitar la búsqueda.
                                key={search}
                                id="order-search"
                                name="q"
                                type="search"
                                autoComplete="off"
                                enterKeyHint="search"
                                maxLength={100}
                                defaultValue={search}
                                className="h-11 sm:h-9"
                            />
                            <Button variant="secondary" className="h-11 sm:h-9">
                                <Search aria-hidden />
                                Buscar
                            </Button>
                        </div>
                        {search !== '' && (
                            <Link
                                href={show(event.id)}
                                className="inline-flex min-h-11 items-center gap-1 self-start text-sm underline underline-offset-4 sm:min-h-9"
                            >
                                <X aria-hidden className="size-4" />
                                Quitar búsqueda
                            </Link>
                        )}
                    </Form>

                    {orders.length === 0 ? (
                        <EmptyState
                            icon={search === '' ? ReceiptText : Search}
                            title={
                                search === ''
                                    ? 'Este evento no tiene órdenes pagadas'
                                    : 'Ninguna orden coincide'
                            }
                            description={
                                search === ''
                                    ? 'Cuando se pague una, aparece aquí.'
                                    : 'Busca por el correo o el nombre del comprador, el número de la orden o el dorsal de un paquete.'
                            }
                        />
                    ) : (
                        <ul className="grid gap-3">
                            {orders.map((order) => (
                                <li key={order.id}>
                                    <OrderRow order={order} />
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
                                    <Link href={pagination.prevUrl}>
                                        Anterior
                                    </Link>
                                </Button>
                            )}
                            {pagination.nextUrl && (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11 sm:h-9"
                                >
                                    <Link href={pagination.nextUrl}>
                                        Siguiente
                                    </Link>
                                </Button>
                            )}
                        </nav>
                    )}
                </section>
            </div>
        </>
    );
}

/**
 * «Liquidar ahora» del evento (RunSettlement, 1.42): crea ya la liquidación
 * de cada fotógrafo y del organizador, solo con lo de este evento, sin
 * esperar el próximo corte. Solo con la subida cerrada, para que ninguna
 * foto nueva cambie el reparto de los paquetes.
 */
function ReleaseNow({
    eventId,
    release,
}: {
    eventId: number;
    release: NonNullable<EventSalesProps['release']>;
}) {
    const { errors } = usePage().props;
    const canRelease = release.uploadClosed && release.pending > 0;

    return (
        <section className="grid gap-3 rounded-lg border bg-card p-4">
            <div className="grid gap-1">
                <h2 className="font-semibold">Liquidar ahora</h2>
                <p className="text-sm text-muted-foreground">
                    {!release.uploadClosed
                        ? 'Se puede cuando cierre la subida: hasta entonces otra foto cambia el reparto de los paquetes.'
                        : release.pending > 0
                          ? `Por liquidar a fotógrafos y organizador: ${formatCop(release.pending)}. Se liquida solo lo de este evento, sin esperar el próximo corte, y después registras cada transferencia en Finanzas.`
                          : 'No hay nada por liquidar: lo de este evento ya está liquidado.'}
                </p>
            </div>

            {errors.settlement && (
                <StatusNotice tone="error" title={errors.settlement} />
            )}

            {canRelease && (
                <Dialog>
                    <DialogTrigger asChild>
                        <Button className="h-11 justify-self-start sm:h-9">
                            <HandCoins aria-hidden />
                            Liquidar ahora
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>Liquidar este evento ahora</DialogTitle>
                        <DialogDescription>
                            Se liquidan {formatCop(release.pending)} de este
                            evento, una liquidación por persona, y quedan por
                            transferir. Quien no esté verificado o no tenga
                            cuenta de pago espera al siguiente corte. Si después
                            un comprador pide el retracto de una orden ya
                            liquidada, la plataforma asume la devolución. Queda
                            registro de quién lo hizo.
                        </DialogDescription>
                        <Form
                            {...PayoutController.releaseEvent.form(eventId)}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                        >
                                            Cancelar
                                        </Button>
                                    </DialogClose>
                                    <Button disabled={processing}>
                                        Liquidar ahora
                                    </Button>
                                </DialogFooter>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}
        </section>
    );
}

function OrderRow({ order }: { order: EventSalesProps['orders'][number] }) {
    const contents = [
        order.photos > 0 &&
            (order.photos === 1 ? '1 foto' : `${order.photos} fotos`),
        order.packages > 0 &&
            (order.packages === 1 ? '1 paquete' : `${order.packages} paquetes`),
    ].filter(Boolean);

    return (
        <Link
            href={adminOrder(order.id)}
            className="flex items-center gap-4 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:bg-accent"
        >
            <div className="grid min-w-0 flex-1 gap-1">
                <p className="truncate font-medium">{order.buyer.name}</p>
                <p className="truncate text-sm text-muted-foreground">
                    {order.buyer.email}
                </p>
                <p className="text-exif text-muted-foreground">
                    Orden {order.id}
                    {order.paidAt && ` · ${formatDateTime(order.paidAt)}`}
                </p>
                {order.refundDue && (
                    <Badge variant="outline" className="gap-1.5">
                        <Undo2
                            aria-hidden
                            className="text-warning-foreground"
                        />
                        Pago por devolver
                    </Badge>
                )}
            </div>
            <div className="grid justify-items-end gap-0.5 text-right">
                <p className="text-figure text-xl font-medium">
                    {formatCop(order.subtotal)}
                </p>
                <p className="text-xs text-muted-foreground">
                    {contents.join(' y ')}
                </p>
            </div>
            <ChevronRight
                aria-hidden
                className="size-4 shrink-0 text-muted-foreground"
            />
        </Link>
    );
}

EventSales.layout = (props: EventSalesProps) => ({
    breadcrumbs: [
        { title: 'Ventas', href: sales() },
        { title: props.event.name, href: show(props.event.id) },
    ],
});
