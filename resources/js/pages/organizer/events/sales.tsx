import { Form, Head } from '@inertiajs/react';
import { Camera, Search } from 'lucide-react';
import EventOrderController from '@/actions/App/Http/Controllers/Organizer/EventOrderController';
import { EmptyState } from '@/components/empty-state';
import { EventStatusBadge } from '@/components/event-status-badge';
import { EventTabs } from '@/components/event-tabs';
import InputError from '@/components/input-error';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { PhotographerFiguresList } from '@/components/sales/photographer-figures-list';
import { SponsoredBadge } from '@/components/sponsored-badge';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime, formatShortDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { edit, index } from '@/routes/organizer/events';
import { index as salesIndex } from '@/routes/organizer/events/sales';
import type { EventStatus } from '@/types/events';
import type { Balances, PhotographerFigures } from '@/types/sales';

type EventSalesProps = {
    event: {
        id: number;
        name: string;
        status: EventStatus;
        usesBibs: boolean;
        sponsored: boolean;
    };
    /** Hay paquetes pagados que todavía no se reparten entre sus fotógrafos. */
    packagesPending: boolean;
    /** Con nombre, sin lo que gana cada uno (§12, decisión 22). */
    photographers: PhotographerFigures[];
    totals: { uploaded: number; sold: number };
    /** Su comisión en el evento, en pesos enteros. */
    commission: Balances & { total: number };
    /** AAAA-MM-DD: hasta cuándo llega lo que está en liquidación; null sin nada en liquidación. */
    settlingBy: string | null;
    /** ISO 8601: el próximo corte de liquidación (§3.4, 1.43). */
    nextCut: string;
    /** El evento patrocinado (§3.6, 1.28); null en los demás. */
    sponsorship: Sponsorship | null;
};

type Sponsorship = {
    /** Fotos que pagó: la suma de sus paquetes. */
    quota: number;
    /** Fotos confirmadas de todos sus fotógrafos. */
    used: number;
    /** Órdenes gratis de los competidores. */
    orders: number;
    downloads: number;
    packages: {
        id: number;
        photos: number;
        amount: number;
        createdAt: string | null;
    }[];
};

/**
 * Ventas del evento para su organizador (GetEventSales, tarea 1.17): qué
 * fotógrafos tiene, cuántas fotos subió y vendió cada uno, y su comisión.
 * No ve lo que gana cada fotógrafo ni quién compró.
 */
export default function EventSales({
    event,
    packagesPending,
    photographers,
    totals,
    commission,
    settlingBy,
    nextCut,
    sponsorship,
}: EventSalesProps) {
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

                {event.status === 'cancelled' && (
                    <StatusNotice tone="warning" title="Evento cancelado">
                        Ya no tiene página pública ni vende fotos. Quien compró
                        conserva sus fotos y lo vendido sigue contando.
                    </StatusNotice>
                )}

                <EventTabs
                    eventId={event.id}
                    current="sales"
                    status={event.status}
                    usesBibs={event.usesBibs}
                    sponsored={event.sponsored}
                />

                <OrderLookup eventId={event.id} />

                {sponsorship ? (
                    <SponsorshipCard sponsorship={sponsorship} />
                ) : (
                    <section
                        aria-labelledby="commission"
                        className="grid gap-3"
                    >
                        <h2 id="commission" className="font-medium">
                            Tu comisión
                        </h2>
                        <div className="grid grid-cols-2 gap-px overflow-hidden rounded-lg border bg-border sm:grid-cols-5">
                            <Figure
                                label="Total"
                                value={commission.total}
                                className="col-span-2 sm:col-span-1"
                            />
                            <Figure
                                label="Pendiente"
                                value={commission.pending}
                            />
                            <Figure
                                label="Disponible"
                                value={commission.available}
                            />
                            <Figure
                                label="En liquidación"
                                value={commission.settling}
                            />
                            <Figure label="Pagado" value={commission.paid} />
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Tu parte queda pendiente mientras el evento recibe
                            fotos. Cuando cierra la subida entra al siguiente
                            corte: se liquida el 15 y el último día de cada mes
                            y el pago llega dentro de los 5 días hábiles
                            siguientes. Próximo corte:{' '}
                            {formatShortDate(nextCut)}.
                            {settlingBy &&
                                ` Lo que está en liquidación te llega a más tardar el ${formatShortDate(settlingBy)}.`}
                        </p>
                    </section>
                )}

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

                    {packagesPending && (
                        <StatusNotice
                            tone="warning"
                            title="Los paquetes aún no cuentan"
                        >
                            Hay paquetes vendidos que todavía no se reparten
                            entre los fotógrafos: se reparten al cerrar la
                            subida. Hasta entonces sus fotos no cuentan como
                            vendidas.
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

/**
 * Abrir una orden pagada del evento para entregarle sus fotos al comprador,
 * por ejemplo por WhatsApp (EventOrderController, 1.30). Con el número y el
 * correo que da el cliente: sin los dos, no hay forma de saber quién compró
 * qué (§12, decisión 22).
 */
function OrderLookup({ eventId }: { eventId: number }) {
    return (
        <section aria-labelledby="order-lookup" className="grid gap-3">
            <h2 id="order-lookup" className="font-medium">
                Entregar las fotos de una orden
            </h2>
            <p className="text-sm text-muted-foreground">
                Si un comprador te pide sus fotos, escribe el número de su orden
                y el correo con que compró. Las ves en grande y las descargas
                para mandárselas.
            </p>
            <Form
                {...EventOrderController.lookup.form(eventId)}
                options={{ preserveScroll: true }}
                className="grid gap-4 rounded-lg border bg-card p-4 sm:grid-cols-[10rem_1fr_auto] sm:items-end"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="order-lookup-number">
                                Número de orden
                            </Label>
                            <Input
                                id="order-lookup-number"
                                name="order"
                                inputMode="numeric"
                                pattern="[0-9]*"
                                autoComplete="off"
                                required
                                aria-invalid={errors.order ? true : undefined}
                                className="h-11 sm:h-9"
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="order-lookup-email">
                                Correo del comprador
                            </Label>
                            <Input
                                id="order-lookup-email"
                                name="email"
                                type="email"
                                autoComplete="off"
                                required
                                aria-invalid={errors.email ? true : undefined}
                                className="h-11 sm:h-9"
                            />
                        </div>
                        <Button className="h-11 sm:h-9" disabled={processing}>
                            {processing ? <Spinner /> : <Search aria-hidden />}
                            Abrir la orden
                        </Button>
                        <InputError
                            message={errors.order ?? errors.email}
                            className="sm:col-span-3"
                        />
                    </>
                )}
            </Form>
        </section>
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
        <div className={cn('bg-card p-4', className)}>
            <p className="text-exif text-muted-foreground">{label}</p>
            <p className="mt-1 text-xl">
                <NumberRoll value={value} format="cop" rollOnMount />
            </p>
        </div>
    );
}

/**
 * El evento patrocinado (§3.6, 1.28): las fotos que pagó, las que usaron
 * sus fotógrafos y cuántos competidores se llevaron sus fotos gratis.
 */
function SponsorshipCard({ sponsorship }: { sponsorship: Sponsorship }) {
    const left = Math.max(0, sponsorship.quota - sponsorship.used);

    return (
        <section aria-labelledby="sponsorship" className="grid gap-3">
            <div className="flex flex-wrap items-center gap-2">
                <h2 id="sponsorship" className="font-medium">
                    Evento patrocinado
                </h2>
                <SponsoredBadge />
            </div>
            <dl className="grid grid-cols-2 rounded-lg border bg-card sm:grid-cols-4">
                <Count label="Fotos pagadas" value={sponsorship.quota} />
                <Count
                    label="Usadas"
                    value={sponsorship.used}
                    className="border-l"
                />
                <Count
                    label="Quedan"
                    value={left}
                    className="border-t sm:border-t-0 sm:border-l"
                />
                <Count
                    label="Descargas gratis"
                    value={sponsorship.downloads}
                    className="border-t border-l sm:border-t-0"
                />
            </dl>
            <p className="text-sm text-muted-foreground">
                Los competidores descargan sus fotos gratis:{' '}
                {sponsorship.orders === 1
                    ? '1 ya se llevó las suyas'
                    : `${formatFigure(sponsorship.orders, 'thousands')} ya se llevaron las suyas`}
                . Los fotógrafos no suben más fotos que las que pagaste; para
                ampliar el cupo, escríbenos.
            </p>
            {sponsorship.packages.length > 0 && (
                <ul className="divide-y rounded-lg border bg-card text-sm">
                    {sponsorship.packages.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-wrap items-baseline justify-between gap-2 p-4"
                        >
                            <span>
                                Paquete de{' '}
                                {formatFigure(item.photos, 'thousands')} fotos
                                {item.createdAt && (
                                    <span className="block text-exif text-muted-foreground">
                                        {formatDateTime(item.createdAt)}
                                    </span>
                                )}
                            </span>
                            <span className="text-figure">
                                {formatFigure(item.amount, 'cop')}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function Count({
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
            <dt className="text-exif text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-xl">
                <NumberRoll value={value} format="thousands" rollOnMount />
            </dd>
        </div>
    );
}

EventSales.layout = (props: EventSalesProps) => ({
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
    ],
});
