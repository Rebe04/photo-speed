import { Form, Head, Link } from '@inertiajs/react';
import { CalendarDays, CalendarX2, Search, X } from 'lucide-react';
import { useState } from 'react';
import EventController from '@/actions/App/Http/Controllers/Admin/EventController';
import { EmptyState } from '@/components/empty-state';
import { EventStatusBadge } from '@/components/event-status-badge';
import InputError from '@/components/input-error';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatEventDate } from '@/lib/format';
import { index } from '@/routes/admin/events';
import type { FinancePagination } from '@/types';
import type { EventStatus } from '@/types/events';

type AdminEvent = {
    id: number;
    name: string;
    /** «2026-11-15». */
    date: string;
    city: string;
    organizer: string;
    status: EventStatus;
    photos: number;
    orders: number;
    /** Inscritos aprobados o pendientes: les llega el aviso. */
    photographers: number;
    canCancel: boolean;
    /** Sin fotos, órdenes ni paquetes patrocinados: se borra del todo. */
    willDelete: boolean;
    cancelledAt: string | null;
    cancellationReason: string | null;
};

type AdminEventsProps = {
    search: string;
    total: number;
    events: AdminEvent[];
    pagination: FinancePagination;
};

/**
 * Eventos del superadmin (EventController@index, tarea 1.41): los
 * publicados de todos los organizadores, para cancelar uno que el
 * organizador canceló. Sin fotos ni órdenes se borra; con ellas queda
 * oculto y sin ventas.
 */
export default function AdminEvents({
    search,
    total,
    events,
    pagination,
}: AdminEventsProps) {
    return (
        <>
            <Head title="Eventos" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <div className="grid gap-1.5">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Eventos
                    </h1>
                    <p className="text-muted-foreground">
                        Los eventos publicados de todos los organizadores. Si un
                        organizador cancela el suyo, cancélalo aquí: sin fotos
                        ni órdenes se borra; con ellas queda oculto y deja de
                        vender.
                    </p>
                </div>

                <Form
                    {...index.form()}
                    className="flex max-w-md flex-col gap-2"
                >
                    <Label htmlFor="event-search">Nombre del evento</Label>
                    <div className="flex gap-2">
                        <Input
                            // Se vacía al quitar la búsqueda.
                            key={search}
                            id="event-search"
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
                            href={index()}
                            className="inline-flex min-h-11 items-center gap-1 self-start text-sm underline underline-offset-4 sm:min-h-9"
                        >
                            <X aria-hidden className="size-4" />
                            Quitar búsqueda
                        </Link>
                    )}
                </Form>

                <p className="text-sm text-muted-foreground">
                    <span className="font-mono text-foreground tabular-nums">
                        {total.toLocaleString('es-CO')}
                    </span>{' '}
                    {total === 1 ? 'evento' : 'eventos'}
                </p>

                {events.length === 0 ? (
                    <EmptyState
                        icon={search === '' ? CalendarDays : Search}
                        title={
                            search === ''
                                ? 'Todavía no hay eventos publicados'
                                : 'Ningún evento coincide'
                        }
                        description={
                            search === ''
                                ? 'Cuando un organizador publique uno, aparece aquí.'
                                : 'Busca por otra parte del nombre, sin importar tildes ni mayúsculas.'
                        }
                    />
                ) : (
                    <ul className="grid gap-3">
                        {events.map((event) => (
                            <li key={event.id}>
                                <EventRow event={event} />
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

function EventRow({ event }: { event: AdminEvent }) {
    const contents = [
        event.photos === 1 ? '1 foto' : `${event.photos} fotos`,
        event.orders === 1 ? '1 orden' : `${event.orders} órdenes`,
        event.photographers === 1
            ? '1 fotógrafo'
            : `${event.photographers} fotógrafos`,
    ];

    return (
        <article className="grid gap-3 rounded-lg border bg-card p-4">
            <div className="grid gap-1.5">
                <EventStatusBadge
                    status={event.status}
                    className="justify-self-start"
                />
                <h2 className="font-medium">{event.name}</h2>
                <p className="text-sm text-muted-foreground">
                    {[formatEventDate(event.date), event.city].join(' · ')}
                </p>
                <p className="text-sm text-muted-foreground">
                    Organiza {event.organizer}
                </p>
                <p className="text-exif text-muted-foreground">
                    {contents.join(' · ')}
                </p>
            </div>

            {event.cancelledAt && (
                <p className="text-sm text-muted-foreground">
                    Cancelado el {formatDateTime(event.cancelledAt)}:{' '}
                    {event.cancellationReason}
                </p>
            )}

            {event.canCancel && <CancelEventDialog event={event} />}
        </article>
    );
}

/**
 * Cancelar con el motivo y el nombre del evento escrito otra vez. Dice de
 * antemano si se borra o queda oculto (CancelEvent).
 */
function CancelEventDialog({ event }: { event: AdminEvent }) {
    const [open, setOpen] = useState(false);
    const notified =
        event.photographers === 0
            ? null
            : event.photographers === 1
              ? 'Al fotógrafo inscrito le llega un correo con el aviso.'
              : `A los ${event.photographers} fotógrafos inscritos les llega un correo con el aviso.`;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    className="h-11 justify-self-start sm:h-9"
                >
                    <CalendarX2 aria-hidden />
                    Cancelar evento
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Cancelar «{event.name}»</DialogTitle>
                <DialogDescription>
                    {event.willDelete
                        ? 'No tiene fotos ni órdenes: se borra del todo, con sus reglas, sus inscripciones, sus cupones y su portada.'
                        : 'Ya tiene fotos u órdenes, así que no se borra: queda oculto. Sale de la página pública y deja de vender; quien compró conserva sus fotos y lo vendido sigue contando.'}{' '}
                    {notified} No tiene vuelta atrás.
                </DialogDescription>
                <Form
                    {...EventController.destroy.form(event.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor={`cancel-reason-${event.id}`}>
                                    Motivo
                                </Label>
                                <Textarea
                                    id={`cancel-reason-${event.id}`}
                                    name="reason"
                                    required
                                    maxLength={500}
                                    rows={3}
                                    placeholder="El organizador canceló la carrera por falta de permisos."
                                    aria-invalid={
                                        errors.reason ? true : undefined
                                    }
                                />
                                <InputError message={errors.reason} />
                            </div>
                            <div className="grid gap-2">
                                <Label
                                    htmlFor={`cancel-confirmation-${event.id}`}
                                >
                                    Escribe el nombre del evento para confirmar
                                </Label>
                                <Input
                                    id={`cancel-confirmation-${event.id}`}
                                    name="confirmation"
                                    required
                                    autoComplete="off"
                                    placeholder={event.name}
                                    className="h-11 sm:h-9"
                                    aria-invalid={
                                        errors.confirmation ? true : undefined
                                    }
                                />
                                <InputError message={errors.confirmation} />
                            </div>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="h-11 sm:h-9"
                                    >
                                        Volver
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                    className="h-11 sm:h-9"
                                >
                                    {processing && <Spinner />}
                                    {event.willDelete
                                        ? 'Borrar evento'
                                        : 'Ocultar evento'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

AdminEvents.layout = {
    breadcrumbs: [{ title: 'Eventos', href: index() }],
};
