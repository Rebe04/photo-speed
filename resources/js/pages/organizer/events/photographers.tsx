import { Form, Head, usePage } from '@inertiajs/react';
import { BadgeCheck, Camera, UserPlus, Users } from 'lucide-react';
import EventPhotographerController from '@/actions/App/Http/Controllers/Organizer/EventPhotographerController';
import { EmptyState } from '@/components/empty-state';
import { EnrollmentStatusBadge } from '@/components/enrollment-status-badge';
import { EventStatusBadge } from '@/components/event-status-badge';
import { EventTabs } from '@/components/event-tabs';
import InputError from '@/components/input-error';
import { StatusNotice } from '@/components/status-notice';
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
import { Textarea } from '@/components/ui/textarea';
import { formatDeadline, formatShortDate } from '@/lib/format';
import { edit, index } from '@/routes/organizer/events';
import { index as photographersIndex } from '@/routes/organizer/events/photographers';
import type {
    EnrollmentMode,
    EnrollmentStatus,
    EventStatus,
} from '@/types/events';

type Enrollment = {
    id: number;
    status: EnrollmentStatus;
    name: string;
    city: string | null;
    instagram: string | null;
    verified: boolean;
    photosCount: number;
    requestedAt: string | null;
    rejectionReason: string | null;
    /** Falso en la inscripción del propio organizador. */
    canReview: boolean;
};

type PhotographersPageProps = {
    event: {
        id: number;
        name: string;
        status: EventStatus;
        eventDate: string;
        usesBibs: boolean;
        sponsored: boolean;
    };
    enrollment: {
        mode: EnrollmentMode | null;
        /** ISO 8601; null mientras no haya reglas. */
        closesAt: string | null;
        isOpen: boolean;
        maxPhotographers: number | null;
        approved: number;
        spotsLeft: number | null;
    };
    photographers: Enrollment[];
    rulesMissing: boolean;
    /** Solo el superadmin invita, aunque las inscripciones cerraron. */
    canInvite: boolean;
};

/**
 * Fotógrafos inscritos en el evento (EventPhotographerController): primero
 * las solicitudes por resolver. Mientras las inscripciones sigan abiertas,
 * el organizador aprueba, rechaza o retira.
 */
export default function EventPhotographersPage({
    event,
    enrollment,
    photographers,
    rulesMissing,
    canInvite,
}: PhotographersPageProps) {
    const isDraft = event.status === 'draft';
    const full = enrollment.spotsLeft === 0;
    // Error de aprobar (otro ocupó el último cupo, o cerraron).
    const { errors } = usePage().props;

    return (
        <>
            <Head title={`Fotógrafos · ${event.name}`} />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-3">
                    <EventStatusBadge status={event.status} />
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {event.name}
                    </h1>
                </header>

                <EventTabs
                    eventId={event.id}
                    current="photographers"
                    status={event.status}
                    usesBibs={event.usesBibs}
                    sponsored={event.sponsored}
                    rulesMissing={rulesMissing}
                />

                {!isDraft && enrollment.closesAt && (
                    <dl className="grid grid-cols-2 gap-4 rounded-lg border bg-card p-4 sm:grid-cols-3">
                        <Figure
                            label="Aprobados"
                            value={
                                enrollment.maxPhotographers === null
                                    ? `${enrollment.approved}`
                                    : `${enrollment.approved} de ${enrollment.maxPhotographers}`
                            }
                        />
                        <Figure
                            label="Inscripción"
                            value={
                                enrollment.mode === 'approval'
                                    ? 'Con aprobación'
                                    : 'Abierta'
                            }
                        />
                        <Figure
                            label={enrollment.isOpen ? 'Cierra el' : 'Cerró el'}
                            value={formatDeadline(enrollment.closesAt)}
                            className="col-span-2 sm:col-span-1"
                        />
                    </dl>
                )}

                {isDraft ? (
                    <EmptyState
                        icon={Users}
                        title="Aún no recibe inscripciones"
                        description="Cuando publiques el evento, los fotógrafos verificados pueden inscribirse. Aquí los vas a ver."
                    />
                ) : (
                    <>
                        {!enrollment.isOpen && (
                            <StatusNotice
                                tone="warning"
                                title="Las inscripciones cerraron"
                            >
                                {canInvite
                                    ? 'Como superadmin, todavía puedes invitar fotógrafos y retirar a un aprobado, con un motivo que queda de registro.'
                                    : 'Los fotógrafos aprobados ya cuentan con su lugar. Ya no puedes aprobar, rechazar ni retirar.'}
                            </StatusNotice>
                        )}

                        {errors.enrollment && (
                            <StatusNotice
                                tone="error"
                                title={errors.enrollment}
                            />
                        )}

                        {canInvite && <InviteForm eventId={event.id} />}

                        {photographers.length === 0 ? (
                            <EmptyState
                                icon={Camera}
                                title="Todavía no hay fotógrafos"
                                description="Cuando un fotógrafo se inscriba, aparece aquí. Comparte el evento con los fotógrafos de tu ciudad."
                            />
                        ) : (
                            <ul className="grid gap-3">
                                {photographers.map((photographer) => (
                                    <EnrollmentCard
                                        key={photographer.id}
                                        eventId={event.id}
                                        enrollment={photographer}
                                        canDecide={
                                            enrollment.isOpen &&
                                            photographer.canReview
                                        }
                                        canRemoveAfterClose={
                                            !enrollment.isOpen &&
                                            canInvite &&
                                            photographer.canReview &&
                                            photographer.status === 'approved'
                                        }
                                        full={full}
                                    />
                                ))}
                            </ul>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

/**
 * Invitar a un fotógrafo verificado por su correo (InvitePhotographer):
 * queda aprobado de una vez, aunque las inscripciones cerraron.
 */
function InviteForm({ eventId }: { eventId: number }) {
    return (
        <Form
            {...EventPhotographerController.invite.form(eventId)}
            options={{ preserveScroll: true }}
            resetOnSuccess
            className="grid gap-3 rounded-lg border bg-card p-4"
        >
            {({ errors, processing }) => (
                <>
                    <div className="grid gap-1.5">
                        <Label htmlFor="invite-email">Invitar fotógrafo</Label>
                        <p
                            id="invite-email-hint"
                            className="text-sm text-muted-foreground"
                        >
                            Escribe el correo de un fotógrafo verificado. Queda
                            aprobado de una vez, aunque las inscripciones hayan
                            cerrado, y le llega un correo.
                        </p>
                    </div>
                    <div className="flex flex-col gap-3 sm:flex-row">
                        <Input
                            id="invite-email"
                            name="email"
                            type="email"
                            required
                            maxLength={255}
                            autoComplete="off"
                            placeholder="fotografo@correo.com"
                            aria-describedby="invite-email-hint"
                            aria-invalid={errors.email ? true : undefined}
                            className="h-11 sm:h-9"
                        />
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-11 sm:h-9"
                        >
                            <UserPlus aria-hidden />
                            Invitar
                        </Button>
                    </div>
                    <InputError message={errors.email} />
                </>
            )}
        </Form>
    );
}

function Figure({
    label,
    value,
    className,
}: {
    label: string;
    value: string;
    className?: string;
}) {
    return (
        <div className={className}>
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="font-medium tabular-nums first-letter:uppercase">
                {value}
            </dd>
        </div>
    );
}

function EnrollmentCard({
    eventId,
    enrollment,
    canDecide,
    canRemoveAfterClose,
    full,
}: {
    eventId: number;
    enrollment: Enrollment;
    canDecide: boolean;
    /** El superadmin retira a un aprobado después del cierre (RejectEnrollment). */
    canRemoveAfterClose: boolean;
    /** Sin cupos: aprobar queda bloqueado. */
    full: boolean;
}) {
    const fullHintId = `full-hint-${enrollment.id}`;
    const canApprove = enrollment.status !== 'approved';

    return (
        <li className="grid gap-4 rounded-lg border bg-card p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="grid min-w-0 gap-1">
                    <p className="flex items-center gap-1.5 font-medium">
                        {enrollment.name}
                        {enrollment.verified && (
                            <BadgeCheck
                                aria-label="Verificado"
                                className="size-4 text-success-foreground"
                            />
                        )}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {[
                            enrollment.city,
                            enrollment.instagram && `@${enrollment.instagram}`,
                            enrollment.requestedAt &&
                                `Se inscribió el ${formatShortDate(enrollment.requestedAt)}`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </div>
                <EnrollmentStatusBadge status={enrollment.status} />
            </div>

            {enrollment.status === 'rejected' && enrollment.rejectionReason && (
                <p className="text-sm text-muted-foreground">
                    Motivo: {enrollment.rejectionReason}
                </p>
            )}

            {canRemoveAfterClose && (
                <div className="flex flex-wrap gap-2">
                    <RejectDialog
                        eventId={eventId}
                        enrollment={enrollment}
                        afterClose
                    />
                </div>
            )}

            {canDecide && (
                <div className="grid gap-2">
                    {/* Formularios hermanos: el diálogo va en un portal, pero
                        su submit subiría por el árbol de React. */}
                    <div className="flex flex-wrap gap-2">
                        {canApprove && (
                            <Form
                                {...EventPhotographerController.approve.form([
                                    eventId,
                                    enrollment.id,
                                ])}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button
                                        variant="outline"
                                        disabled={processing || full}
                                        aria-describedby={
                                            full ? fullHintId : undefined
                                        }
                                        className="h-11 sm:h-9"
                                    >
                                        Aprobar
                                    </Button>
                                )}
                            </Form>
                        )}
                        {enrollment.status !== 'rejected' && (
                            <RejectDialog
                                eventId={eventId}
                                enrollment={enrollment}
                            />
                        )}
                    </div>
                    {canApprove && full && (
                        <p
                            id={fullHintId}
                            className="text-sm text-muted-foreground"
                        >
                            No quedan cupos. Para aprobarlo, sube el cupo en las
                            reglas o retira a otro fotógrafo.
                        </p>
                    )}
                </div>
            )}
        </li>
    );
}

/**
 * Rechazar una solicitud o retirar a un aprobado, con motivo opcional.
 * Después del cierre (solo el superadmin) el motivo es obligatorio.
 */
function RejectDialog({
    eventId,
    enrollment,
    afterClose = false,
}: {
    eventId: number;
    enrollment: Enrollment;
    afterClose?: boolean;
}) {
    const removing = enrollment.status === 'approved';
    const fieldId = `reason-${enrollment.id}`;

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button type="button" variant="ghost" className="h-11 sm:h-9">
                    {removing ? 'Retirar' : 'Rechazar'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {removing
                        ? `Retirar a ${enrollment.name} del evento`
                        : `Rechazar a ${enrollment.name}`}
                </DialogTitle>
                <DialogDescription>
                    {afterClose ? (
                        <>
                            Libera su cupo y le avisamos por correo con el
                            motivo. Las fotos que ya subió
                            {enrollment.photosCount > 0
                                ? ` (${enrollment.photosCount.toLocaleString('es-CO')})`
                                : ''}{' '}
                            siguen a la venta, pero no sube más. Queda registro
                            de quién lo retiró y por qué.
                        </>
                    ) : (
                        <>
                            {removing
                                ? 'Libera su cupo y le avisamos por correo. '
                                : 'Le avisamos por correo. '}
                            No podrá volver a inscribirse, pero tú puedes
                            aprobarlo después mientras las inscripciones sigan
                            abiertas.
                        </>
                    )}
                </DialogDescription>

                <Form
                    {...EventPhotographerController.reject.form([
                        eventId,
                        enrollment.id,
                    ])}
                    options={{ preserveScroll: true }}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor={fieldId}>
                                    {afterClose
                                        ? 'Motivo'
                                        : 'Motivo (opcional)'}
                                </Label>
                                <Textarea
                                    id={fieldId}
                                    name="reason"
                                    required={afterClose}
                                    rows={3}
                                    maxLength={500}
                                    placeholder="Ya tenemos fotógrafos en esa zona del recorrido."
                                    aria-invalid={
                                        errors.reason ? true : undefined
                                    }
                                />
                                <InputError message={errors.reason} />
                                <InputError message={errors.enrollment} />
                            </div>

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
                                    {removing ? 'Retirar' : 'Rechazar'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

EventPhotographersPage.layout = (props: PhotographersPageProps) => ({
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        { title: props.event.name, href: edit(props.event.id) },
        { title: 'Fotógrafos', href: photographersIndex(props.event.id) },
    ],
});
