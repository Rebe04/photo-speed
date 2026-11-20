import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { CircleCheck, Circle, Link2 } from 'lucide-react';
import { useEffect } from 'react';
import EventController from '@/actions/App/Http/Controllers/Organizer/EventController';
import { CoverUploader } from '@/components/cover-uploader';
import { EventForm } from '@/components/event-form';
import { EventTabs } from '@/components/event-tabs';
import { EventStatusBadge } from '@/components/event-status-badge';
import { SponsoredBadge } from '@/components/sponsored-badge';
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
import { edit, index } from '@/routes/organizer/events';
import { edit as editRules } from '@/routes/organizer/events/rules';
import { index as sponsorship } from '@/routes/organizer/events/sponsorship';
import type { EditableEvent, SportOption } from '@/types/events';

type EditEventProps = {
    event: EditableEvent;
    sports: SportOption[];
};

// La hora de inicio solo falta en eventos creados antes de pedirla, y los
// precios bajo el mínimo solo si el admin lo subió después de guardarlos:
// se muestran únicamente si faltan.
const requirements = [
    { key: 'start_time', label: 'Hora de inicio guardada' },
    { key: 'cover', label: 'Portada subida y procesada' },
    { key: 'cover_credit', label: 'Crédito de la portada guardado' },
    { key: 'rules', label: 'Reglas configuradas' },
    { key: 'prices', label: 'Precios desde el mínimo de la plataforma' },
    // El evento patrocinado (1.28b).
    {
        key: 'sponsorship',
        label: 'Compra un paquete de fotos para publicar el evento patrocinado',
    },
    {
        key: 'sponsorship_pending',
        label: 'Espera a que confirmemos el pago de tu paquete',
    },
] as const;

const shownOnlyIfMissing = new Set([
    'start_time',
    'prices',
    'sponsorship',
    'sponsorship_pending',
]);

/**
 * Editar un evento (EventController@edit). En borrador, la acción
 * principal es publicar; ya publicado, guardar los cambios.
 */
export default function EditEvent({ event, sports }: EditEventProps) {
    const isDraft = event.status === 'draft';
    const processing = event.coverStatus === 'processing';

    // Mientras la cola procesa la portada, se consulta solo el evento.
    const { start, stop } = usePoll(
        2500,
        { only: ['event'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (processing) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [processing, start, stop]);

    return (
        <>
            <Head title={event.name} />

            <div className="flex w-full max-w-2xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-3">
                    <div className="flex flex-wrap gap-2">
                        <EventStatusBadge status={event.status} />
                        {/* Lo activa el superadmin, o su primer paquete (1.28b). */}
                        {event.sponsored && <SponsoredBadge />}
                    </div>
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {event.name}
                    </h1>
                    <div className="grid gap-1 text-sm">
                        <p className="flex items-center gap-2 text-muted-foreground">
                            <Link2 aria-hidden className="size-4 shrink-0" />
                            Dirección pública
                        </p>
                        <p className="font-mono text-sm break-all">
                            {event.publicUrl}
                        </p>
                        <p className="text-muted-foreground">
                            {isDraft
                                ? 'Sigue al nombre y a la fecha hasta que publiques; después queda fija.'
                                : 'Ya es definitiva. La página del evento se abre cuando esté lista.'}
                        </p>
                    </div>
                </header>

                <EventTabs
                    eventId={event.id}
                    current="details"
                    status={event.status}
                    usesBibs={event.usesBibs}
                    sponsored={event.sponsored}
                    rulesMissing={event.missingForPublication.includes('rules')}
                />

                {isDraft && <PublishPanel event={event} />}

                <Form
                    {...EventController.update.form(event.id)}
                    options={{ preserveScroll: true }}
                    className="grid gap-6"
                >
                    {({ processing: saving, errors }) => (
                        <>
                            <EventForm
                                sports={sports}
                                errors={errors}
                                event={event}
                                cover={
                                    <CoverUploader
                                        eventId={event.id}
                                        cover={event.cover}
                                        status={event.coverStatus}
                                    />
                                }
                            />

                            <Button
                                variant={isDraft ? 'outline' : 'default'}
                                disabled={saving}
                                className="h-12 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                            >
                                Guardar cambios
                            </Button>
                        </>
                    )}
                </Form>

                {event.can.delete && <DeleteDraft event={event} />}
            </div>
        </>
    );
}

function PublishPanel({ event }: { event: EditableEvent }) {
    const ready = event.missingForPublication.length === 0;

    return (
        <section className="grid gap-4 rounded-lg border bg-card p-4 sm:p-5">
            <div className="grid gap-1">
                <h2 className="font-display text-lg font-bold font-stretch-semi-expanded">
                    Publicar el evento
                </h2>
                <p className="text-sm text-muted-foreground">
                    Al publicarlo, los fotógrafos pueden inscribirse.
                </p>
            </div>

            <ul className="grid gap-2 text-sm">
                {requirements
                    .filter(
                        ({ key }) =>
                            !shownOnlyIfMissing.has(key) ||
                            event.missingForPublication.includes(key),
                    )
                    .map(({ key, label }) => {
                        const done = !event.missingForPublication.includes(key);
                        const Icon = done ? CircleCheck : Circle;

                        return (
                            <li key={key} className="flex items-center gap-2">
                                <Icon
                                    aria-hidden
                                    className={
                                        done
                                            ? 'size-4 text-success-foreground'
                                            : 'size-4 text-muted-foreground'
                                    }
                                />
                                <span
                                    className={
                                        done
                                            ? undefined
                                            : 'text-muted-foreground'
                                    }
                                >
                                    {(key === 'rules' ||
                                        key === 'sponsorship' ||
                                        key === 'sponsorship_pending') &&
                                    !done ? (
                                        <Link
                                            href={
                                                key === 'rules'
                                                    ? editRules(event.id)
                                                    : sponsorship(event.id)
                                            }
                                            className="underline underline-offset-4 hover:text-foreground"
                                        >
                                            {label}
                                        </Link>
                                    ) : (
                                        label
                                    )}
                                    <span className="sr-only">
                                        {done ? ' (listo)' : ' (falta)'}
                                    </span>
                                </span>
                            </li>
                        );
                    })}
            </ul>

            <Dialog>
                <DialogTrigger asChild>
                    <Button
                        disabled={!ready}
                        className="h-12 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                    >
                        Publicar evento
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>¿Publicar «{event.name}»?</DialogTitle>
                    <DialogDescription>
                        Un evento publicado no se puede despublicar ni borrar.
                        Vas a poder seguir editando sus datos, menos la
                        dirección pública.
                    </DialogDescription>
                    <Form
                        {...EventController.publish.form(event.id)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing, errors }) => (
                            <>
                                <InputError
                                    message={
                                        errors.cover ??
                                        errors.cover_credit ??
                                        errors.rules
                                    }
                                />
                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                        >
                                            Todavía no
                                        </Button>
                                    </DialogClose>
                                    <Button disabled={processing}>
                                        Publicar
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </section>
    );
}

function DeleteDraft({ event }: { event: EditableEvent }) {
    return (
        <section className="grid gap-3 border-t pt-6">
            <div className="grid gap-1">
                <h2 className="text-sm font-medium">Borrar el borrador</h2>
                <p className="text-sm text-muted-foreground">
                    Se borra con su portada. Los eventos publicados no se pueden
                    borrar.
                </p>
            </div>
            <Dialog>
                <DialogTrigger asChild>
                    <Button
                        variant="destructive"
                        className="h-11 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                    >
                        Borrar borrador
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>¿Borrar «{event.name}»?</DialogTitle>
                    <DialogDescription>No se puede deshacer.</DialogDescription>
                    <Form {...EventController.destroy.form(event.id)}>
                        {({ processing }) => (
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancelar
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Borrar
                                </Button>
                            </DialogFooter>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </section>
    );
}

EditEvent.layout = (props: EditEventProps) => ({
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        { title: props.event.name, href: edit(props.event.id) },
    ],
});
