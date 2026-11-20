import { Form, Head } from '@inertiajs/react';
import { Clock, ExternalLink, HeartHandshake, Search } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import SponsorshipController from '@/actions/App/Http/Controllers/Admin/SponsorshipController';
import { EmptyState } from '@/components/empty-state';
import { EventStatusBadge } from '@/components/event-status-badge';
import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
import { SponsoredBadge } from '@/components/sponsored-badge';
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
import { Textarea } from '@/components/ui/textarea';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    formatCop,
    formatDateTime,
    formatEventDate,
    formatThousands,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/sponsored';
import type { EventStatus } from '@/types/events';

type EventSummary = {
    id: number;
    name: string;
    slug: string;
    status: EventStatus;
    eventDate: string;
    organizer: string;
    /** Por qué el modo ya no puede cambiar; null: puede. */
    lockedReason: string | null;
};

type Package = {
    id: number;
    photos: number;
    amount: number;
    /** Etiqueta del método («Transferencia», «Nequi»…). */
    method: string;
    reference: string | null;
    /** Aprobado, en revisión… (1.28b). Solo los aprobados cuentan para el cupo. */
    status:
        | 'awaiting_payment'
        | 'in_review'
        | 'approved'
        | 'rejected'
        | 'expired';
    statusLabel: string;
    /** Lo dio el superadmin, o lo compró el organizador en línea o por transferencia. */
    source: 'admin' | 'online' | 'transfer';
    createdAt: string | null;
};

/** Un comprobante de transferencia por revisar (1.28b). */
type Review = Package & {
    event: { id: number; name: string; status: EventStatus };
    organizer: { name: string; email: string };
    /** Enlace temporal al comprobante, privado. */
    receiptUrl: string | null;
};

type SponsoredEvent = EventSummary & {
    /** Fotos pagadas: la suma de los paquetes. */
    quota: number;
    /** Fotos confirmadas de todos sus fotógrafos. */
    used: number;
    /** Órdenes gratis pagadas. */
    orders: number;
    downloads: number;
    packages: Package[];
};

type SponsoredProps = {
    reviews: Review[];
    events: SponsoredEvent[];
    search: string;
    results: EventSummary[];
    methods: { value: string; label: string }[];
};

/**
 * Admin → Patrocinados (SponsorshipController, tarea 1.28), solo el
 * superadmin: los eventos en los que el organizador paga por adelantado y
 * los competidores descargan gratis (§3.6). Se activa en borrador; después
 * de publicado, solo antes de que haya fotos y de que empiece el evento, y
 * los fotógrafos inscritos deben aceptar las condiciones nuevas. Arriba,
 * los comprobantes de transferencia por revisar (1.28b).
 */
export default function Sponsored({
    reviews,
    events,
    search,
    results,
    methods,
}: SponsoredProps) {
    return (
        <>
            <Head title="Patrocinados" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <div className="grid gap-1.5">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Patrocinados
                    </h1>
                    <p className="max-w-prose text-muted-foreground">
                        El organizador paga por adelantado un paquete de fotos y
                        los competidores descargan las suyas gratis. Los
                        fotógrafos cobran por fuera, con el organizador. El
                        evento no recibe más fotos que las pagadas.
                    </p>
                </div>

                {reviews.length > 0 && <Reviews reviews={reviews} />}

                <section className="grid gap-3">
                    <h2 className="font-semibold">Activar en un evento</h2>
                    <Form
                        {...index.form()}
                        className="flex flex-col gap-2 sm:flex-row sm:items-end"
                    >
                        <div className="grid flex-1 gap-2">
                            <Label htmlFor="sponsored-search">
                                Nombre del evento
                            </Label>
                            <Input
                                key={search}
                                id="sponsored-search"
                                name="q"
                                type="search"
                                autoComplete="off"
                                enterKeyHint="search"
                                maxLength={100}
                                defaultValue={search}
                                className="h-11 sm:h-9"
                            />
                        </div>
                        <Button
                            type="submit"
                            variant="outline"
                            className="h-11 sm:h-9"
                        >
                            <Search aria-hidden />
                            Buscar
                        </Button>
                    </Form>

                    {search !== '' &&
                        (results.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Ningún evento en borrador o publicado se llama
                                así.
                            </p>
                        ) : (
                            <ul className="divide-y rounded-lg border bg-card">
                                {results.map((event) => (
                                    <li
                                        key={event.id}
                                        className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <EventHeading event={event} />
                                        <SetSponsored
                                            event={event}
                                            sponsored={false}
                                        />
                                    </li>
                                ))}
                            </ul>
                        ))}
                </section>

                <section className="grid gap-3">
                    <h2 className="font-semibold">Eventos patrocinados</h2>
                    {events.length === 0 ? (
                        <EmptyState
                            icon={HeartHandshake}
                            title="Todavía no hay eventos patrocinados"
                            description="Busca un evento arriba para activarlo."
                        />
                    ) : (
                        <ul className="grid gap-4">
                            {events.map((event) => (
                                <SponsoredEventCard
                                    key={event.id}
                                    event={event}
                                    methods={methods}
                                />
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

function EventHeading({ event }: { event: EventSummary }) {
    return (
        <div className="grid min-w-0 gap-1.5">
            <p className="font-medium break-words">{event.name}</p>
            <p className="text-exif text-muted-foreground">
                {formatEventDate(event.eventDate)} · {event.organizer}
            </p>
            <div className="flex flex-wrap gap-2">
                <EventStatusBadge status={event.status} />
            </div>
        </div>
    );
}

function SponsoredEventCard({
    event,
    methods,
}: {
    event: SponsoredEvent;
    methods: SponsoredProps['methods'];
}) {
    const left = Math.max(0, event.quota - event.used);
    const usedPercent =
        event.quota === 0 ? 0 : Math.min(100, (event.used / event.quota) * 100);
    const paid = event.packages
        .filter((item) => item.status === 'approved')
        .reduce((total, item) => total + item.amount, 0);

    return (
        <li className="flex flex-col gap-4 rounded-lg border bg-card p-4 sm:p-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <EventHeading event={event} />
                <SponsoredBadge className="self-start" />
            </div>

            <div className="grid gap-2">
                <div className="flex flex-wrap items-baseline justify-between gap-2 text-sm">
                    <span>
                        <span className="text-figure font-medium">
                            {formatThousands(event.used)}
                        </span>{' '}
                        de {formatThousands(event.quota)} fotos usadas
                    </span>
                    <span className="text-muted-foreground">
                        {event.quota === 0
                            ? 'Sin paquetes: la subida está cerrada'
                            : `Quedan ${formatThousands(left)}`}
                    </span>
                </div>
                <div
                    role="progressbar"
                    aria-label="Fotos usadas del cupo"
                    aria-valuemin={0}
                    aria-valuemax={event.quota}
                    aria-valuenow={event.used}
                    className="h-2 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className={cn(
                            'h-full rounded-full bg-primary',
                            left === 0 && event.quota > 0 && 'bg-destructive',
                        )}
                        style={{ width: `${usedPercent}%` }}
                    />
                </div>
            </div>

            <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
                <Stat label="Órdenes gratis" value={event.orders} />
                <Stat label="Descargas" value={event.downloads} />
                <Stat label="Pagado" value={formatCop(paid)} />
            </dl>

            {event.packages.length > 0 && (
                <div className="grid gap-2">
                    <h3 className="text-sm font-medium">Paquetes</h3>
                    <ul className="divide-y rounded-md border text-sm">
                        {event.packages.map((item) => (
                            <li
                                key={item.id}
                                className="flex flex-wrap items-baseline justify-between gap-2 p-3"
                            >
                                <span>
                                    {formatThousands(item.photos)} fotos ·{' '}
                                    {item.method}
                                    {item.reference && ` · ${item.reference}`}
                                    {item.status !== 'approved' && (
                                        <Badge
                                            variant="outline"
                                            className="ml-2 gap-1.5"
                                        >
                                            <Clock aria-hidden />
                                            {item.statusLabel}
                                        </Badge>
                                    )}
                                    {item.createdAt && (
                                        <span className="block text-exif text-muted-foreground">
                                            {formatDateTime(item.createdAt)}
                                        </span>
                                    )}
                                </span>
                                <span className="text-figure font-medium">
                                    {formatCop(item.amount)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <NewPackage eventId={event.id} methods={methods} />

            <div className="flex flex-wrap items-center gap-3 border-t pt-4">
                <SetSponsored event={event} sponsored />
            </div>
        </li>
    );
}

/**
 * Los comprobantes de transferencia que subieron los organizadores (1.28b):
 * aprobarlo suma el paquete al cupo y, en borrador, deja el evento
 * patrocinado; rechazarlo pide un motivo. Al organizador le llega un correo.
 */
function Reviews({ reviews }: { reviews: Review[] }) {
    return (
        <section className="grid gap-3">
            <h2 className="font-semibold">Comprobantes por revisar</h2>
            <ul className="grid gap-3">
                {reviews.map((review) => (
                    <li
                        key={review.id}
                        className="grid gap-3 rounded-lg border bg-card p-4"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="grid min-w-0 gap-1">
                                <p className="font-medium break-words">
                                    {review.event.name}
                                </p>
                                <p className="text-exif break-all text-muted-foreground">
                                    {review.organizer.name} ·{' '}
                                    {review.organizer.email}
                                </p>
                                <p className="text-sm">
                                    {formatThousands(review.photos)} fotos
                                    {review.createdAt &&
                                        ` · ${formatDateTime(review.createdAt)}`}
                                </p>
                            </div>
                            <p className="text-figure text-lg font-medium">
                                {formatCop(review.amount)}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {review.receiptUrl && (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11 sm:h-9"
                                >
                                    <a
                                        href={review.receiptUrl}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <ExternalLink aria-hidden />
                                        Ver comprobante
                                    </a>
                                </Button>
                            )}
                            <Form
                                {...SponsorshipController.approve.form(
                                    review.id,
                                )}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="h-11 sm:h-9"
                                    >
                                        Aprobar
                                    </Button>
                                )}
                            </Form>
                            <RejectReview review={review} />
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function RejectReview({ review }: { review: Review }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                variant="outline"
                onClick={() => setOpen(true)}
                className="h-11 sm:h-9"
            >
                Rechazar
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogTitle>Rechazar el comprobante</DialogTitle>
                    <DialogDescription>
                        El paquete no cuenta para el cupo. Al organizador le
                        llega un correo con el motivo, y puede comprarlo otra
                        vez.
                    </DialogDescription>
                    <Form
                        {...SponsorshipController.reject.form(review.id)}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setOpen(false)}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor={`reject-reason-${review.id}`}
                                    >
                                        Motivo
                                    </Label>
                                    <Textarea
                                        id={`reject-reason-${review.id}`}
                                        name="reason"
                                        required
                                        maxLength={300}
                                        placeholder="El comprobante no se lee."
                                    />
                                    <InputError message={errors.reason} />
                                    <InputError message={errors.package} />
                                </div>
                                <DialogFooter className="gap-2">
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
                                        variant="destructive"
                                        disabled={processing}
                                        className="h-11 sm:h-9"
                                    >
                                        Rechazar
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </>
    );
}

function Stat({ label, value }: { label: string; value: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-exif text-muted-foreground">{label}</dt>
            <dd className="text-figure font-medium">{value}</dd>
        </div>
    );
}

/**
 * Registrar un paquete prepagado: las fotos y lo que pagó el organizador,
 * fuera de la pasarela. El formulario se monta de nuevo al guardar para
 * vaciar el monto.
 */
function NewPackage({
    eventId,
    methods,
}: {
    eventId: number;
    methods: SponsoredProps['methods'];
}) {
    const [version, setVersion] = useState(0);
    const [method, setMethod] = useState(methods[0]?.value ?? 'transfer');

    return (
        <Form
            key={version}
            {...SponsorshipController.storePackage.form(eventId)}
            options={{ preserveScroll: true }}
            onSuccess={() => setVersion((current) => current + 1)}
            className="grid gap-4 rounded-md border p-4"
        >
            {({ processing, errors }) => (
                <>
                    <h3 className="text-sm font-medium">Registrar paquete</h3>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id={`package-photos-${eventId}`}
                            label="Fotos"
                            error={errors.photos}
                        >
                            <Input
                                id={`package-photos-${eventId}`}
                                name="photos"
                                type="number"
                                required
                                min={1}
                                step={1}
                                inputMode="numeric"
                                placeholder="1000"
                                aria-invalid={errors.photos ? true : undefined}
                                className="h-11 font-mono tabular-nums sm:h-9"
                            />
                        </Field>
                        <Field
                            id={`package-amount-${eventId}`}
                            label="Monto que pagó"
                            hint="Lo del trato con el organizador; 0 si fue sin pago."
                            error={errors.amount}
                        >
                            <MoneyInput
                                id={`package-amount-${eventId}`}
                                name="amount"
                                required
                                aria-invalid={errors.amount ? true : undefined}
                                className="h-11 sm:h-9"
                            />
                        </Field>
                        <Field
                            id={`package-method-${eventId}`}
                            label="Cómo pagó"
                            error={errors.method}
                        >
                            <Select
                                name="method"
                                value={method}
                                onValueChange={setMethod}
                            >
                                <SelectTrigger
                                    id={`package-method-${eventId}`}
                                    className="h-11 w-full sm:h-9"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {methods.map((option) => (
                                        <SelectItem
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field
                            id={`package-reference-${eventId}`}
                            label="Referencia (opcional)"
                            error={errors.reference}
                        >
                            <Input
                                id={`package-reference-${eventId}`}
                                name="reference"
                                maxLength={100}
                                autoComplete="off"
                                className="h-11 sm:h-9"
                            />
                        </Field>
                    </div>
                    <Button
                        type="submit"
                        disabled={processing}
                        className="h-11 sm:h-9 sm:justify-self-start"
                    >
                        Registrar paquete
                    </Button>
                </>
            )}
        </Form>
    );
}

/**
 * Activar o quitar el modo. En borrador va directo; publicado, pide
 * confirmar, porque a los fotógrafos inscritos les llega un correo y no
 * suben fotos hasta aceptar las condiciones nuevas.
 */
function SetSponsored({
    event,
    sponsored,
}: {
    event: EventSummary;
    /** Si hoy es patrocinado: el botón lo quita. */
    sponsored: boolean;
}) {
    const [confirming, setConfirming] = useState(false);
    const label = sponsored ? 'Quitar patrocinado' : 'Activar patrocinado';
    const draft = event.status === 'draft';

    if (event.lockedReason !== null) {
        return (
            <div className="grid gap-1.5 sm:justify-items-end">
                <Button variant="outline" disabled className="h-11 sm:h-9">
                    {label}
                </Button>
                <p className="text-sm text-muted-foreground">
                    {event.lockedReason}
                </p>
            </div>
        );
    }

    const form = (onDone?: () => void) => (
        <Form
            {...SponsorshipController.update.form(event.id)}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
        >
            {({ processing, errors }) => (
                <>
                    <input
                        type="hidden"
                        name="sponsored"
                        value={sponsored ? '0' : '1'}
                    />
                    <Button
                        type="submit"
                        variant={sponsored ? 'outline' : 'default'}
                        disabled={processing}
                        className="h-11 w-full sm:h-9 sm:w-auto"
                    >
                        {draft ? label : 'Confirmar'}
                    </Button>
                    <InputError message={errors.sponsored} />
                </>
            )}
        </Form>
    );

    if (draft) {
        return form();
    }

    return (
        <>
            <Button
                variant={sponsored ? 'outline' : 'default'}
                onClick={() => setConfirming(true)}
                className="h-11 sm:h-9"
            >
                {label}
            </Button>
            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogTitle>{label}</DialogTitle>
                    <DialogDescription>
                        El evento ya está publicado y los fotógrafos se
                        inscribieron con otras condiciones. A los inscritos les
                        llega un correo y no pueden subir fotos hasta aceptar
                        las condiciones nuevas.
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                Cancelar
                            </Button>
                        </DialogClose>
                        {form(() => setConfirming(false))}
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function Field({
    id,
    label,
    hint,
    error,
    children,
}: {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-sm text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

Sponsored.layout = {
    breadcrumbs: [{ title: 'Patrocinados', href: index() }],
};
