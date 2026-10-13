import { Form, Head } from '@inertiajs/react';
import { Building2, Camera, ShieldCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import OrganizerReviewController from '@/actions/App/Http/Controllers/Admin/OrganizerReviewController';
import PhotographerVerificationController from '@/actions/App/Http/Controllers/Admin/PhotographerVerificationController';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PayoutAccountSummary } from '@/components/payout-account-summary';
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatShortDate } from '@/lib/format';
import { index } from '@/routes/admin/verifications';
import type { PayoutAccountSummary as Summary } from '@/types';

type Person = {
    name: string;
    email: string;
    phone: string | null;
    /** «CC 1020304050», completo: el admin lo necesita para verificar. */
    document: string | null;
};

type VerificationsProps = {
    organizers: {
        id: number;
        organizationName: string;
        nit: string | null;
        submittedAt: string | null;
        user: Person;
    }[];
    photographers: {
        id: number;
        displayName: string;
        city: string;
        instagram: string | null;
        /** Cuándo envió la postulación a revisión (1.3b). */
        submittedAt: string | null;
        user: Person;
        payoutAccount: Summary | null;
        /** Tiene documento y cuenta de pago: se puede verificar. */
        ready: boolean;
    }[];
};

/**
 * Cola de verificaciones del admin (GetVerificationQueue): solicitudes de
 * organizador y postulaciones de fotógrafo enviadas a revisión, las más
 * antiguas primero. Las dos se aprueban o se rechazan con un motivo.
 */
export default function Verifications({
    organizers,
    photographers,
}: VerificationsProps) {
    const empty = organizers.length === 0 && photographers.length === 0;

    return (
        <>
            <Head title="Verificaciones" />

            <div className="flex flex-1 flex-col gap-8 p-4 lg:p-6">
                <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                    Verificaciones
                </h1>

                {empty ? (
                    <EmptyState
                        icon={ShieldCheck}
                        title="No hay nada por revisar"
                        description="Cuando alguien pida organizar eventos o un fotógrafo complete su perfil, aparece aquí."
                    />
                ) : (
                    <>
                        <QueueSection
                            title="Solicitudes de organizador"
                            count={organizers.length}
                            emptyText="No hay solicitudes pendientes."
                        >
                            {organizers.map((organizer) => (
                                <OrganizerCard
                                    key={organizer.id}
                                    organizer={organizer}
                                />
                            ))}
                        </QueueSection>

                        <QueueSection
                            title="Fotógrafos por verificar"
                            count={photographers.length}
                            emptyText="Todos los fotógrafos están verificados."
                        >
                            {photographers.map((photographer) => (
                                <PhotographerCard
                                    key={photographer.id}
                                    photographer={photographer}
                                />
                            ))}
                        </QueueSection>
                    </>
                )}
            </div>
        </>
    );
}

function QueueSection({
    title,
    count,
    emptyText,
    children,
}: {
    title: string;
    count: number;
    emptyText: string;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-3">
            <h2 className="flex items-baseline gap-2 text-lg font-semibold">
                {title}
                <span className="text-exif text-muted-foreground">{count}</span>
            </h2>
            {count === 0 ? (
                <p className="text-sm text-muted-foreground">{emptyText}</p>
            ) : (
                <ul className="grid gap-3 lg:grid-cols-2">{children}</ul>
            )}
        </section>
    );
}

function PersonDetails({ person }: { person: Person }) {
    return (
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            <dt className="text-muted-foreground">Persona</dt>
            <dd className="min-w-0 truncate">{person.name}</dd>
            <dt className="text-muted-foreground">Correo</dt>
            <dd className="min-w-0 truncate">{person.email}</dd>
            <dt className="text-muted-foreground">Celular</dt>
            <dd className="text-exif">{person.phone ?? 'Sin celular'}</dd>
            <dt className="text-muted-foreground">Documento</dt>
            <dd className="text-exif">{person.document ?? 'Sin documento'}</dd>
        </dl>
    );
}

function OrganizerCard({
    organizer,
}: {
    organizer: VerificationsProps['organizers'][number];
}) {
    return (
        <li className="grid gap-4 rounded-lg border bg-card p-4">
            <div className="flex items-start gap-3">
                <Building2 className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                <div className="grid min-w-0 gap-1">
                    <p className="font-medium">{organizer.organizationName}</p>
                    <p className="text-exif text-muted-foreground">
                        {organizer.nit ? `NIT ${organizer.nit}` : 'Sin NIT'}
                        {organizer.submittedAt &&
                            ` · ${formatShortDate(organizer.submittedAt)}`}
                    </p>
                </div>
            </div>

            <PersonDetails person={organizer.user} />

            <div className="flex flex-wrap gap-2">
                <Form {...OrganizerReviewController.approve.form(organizer.id)}>
                    {({ processing }) => (
                        <Button
                            variant="outline"
                            disabled={processing}
                            className="h-11 sm:h-9"
                        >
                            Aprobar
                        </Button>
                    )}
                </Form>
                <RejectDialog
                    id={`organizer-${organizer.id}`}
                    title={`Rechazar la solicitud de ${organizer.organizationName}`}
                    action={OrganizerReviewController.reject.form(organizer.id)}
                    placeholder="No encontramos el NIT en el RUES."
                />
            </div>
        </li>
    );
}

function RejectDialog({
    id,
    title,
    action,
    placeholder,
}: {
    id: string;
    title: string;
    action: ReturnType<typeof OrganizerReviewController.reject.form>;
    placeholder: string;
}) {
    const fieldId = `reason-${id}`;

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="ghost" className="h-11 sm:h-9">
                    Rechazar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>
                    El motivo le llega por correo. Escríbelo de forma que sepa
                    qué corregir para enviarla de nuevo.
                </DialogDescription>

                <Form {...action} className="grid gap-6">
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor={fieldId}>Motivo</Label>
                                <Textarea
                                    id={fieldId}
                                    name="reason"
                                    rows={3}
                                    maxLength={500}
                                    required
                                    placeholder={placeholder}
                                    aria-invalid={
                                        errors.reason ? true : undefined
                                    }
                                />
                                <InputError message={errors.reason} />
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
                                    Rechazar
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function PhotographerCard({
    photographer,
}: {
    photographer: VerificationsProps['photographers'][number];
}) {
    const hintId = `verify-hint-${photographer.id}`;

    return (
        <li className="grid gap-4 rounded-lg border bg-card p-4">
            <div className="flex items-start gap-3">
                <Camera className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                <div className="grid min-w-0 gap-1">
                    <p className="font-medium">{photographer.displayName}</p>
                    <p className="text-sm text-muted-foreground">
                        {photographer.city}
                        {photographer.instagram &&
                            ` · @${photographer.instagram}`}
                    </p>
                    {photographer.submittedAt && (
                        <p className="text-exif text-muted-foreground">
                            Enviada el{' '}
                            {formatShortDate(photographer.submittedAt)}
                        </p>
                    )}
                </div>
            </div>

            <PersonDetails person={photographer.user} />

            {photographer.payoutAccount ? (
                <PayoutAccountSummary account={photographer.payoutAccount} />
            ) : (
                <p className="text-sm text-muted-foreground">
                    Todavía no registra cuenta de pago.
                </p>
            )}

            <div className="flex flex-wrap items-start gap-2">
                <Form
                    {...PhotographerVerificationController.verify.form(
                        photographer.id,
                    )}
                    className="grid gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <Button
                                variant="outline"
                                disabled={processing || !photographer.ready}
                                aria-describedby={
                                    photographer.ready ? undefined : hintId
                                }
                                className="h-11 w-fit sm:h-9"
                            >
                                Verificar
                            </Button>
                            {!photographer.ready && (
                                <p
                                    id={hintId}
                                    className="text-sm text-muted-foreground"
                                >
                                    Para verificarlo, primero tiene que
                                    registrar su documento y su cuenta de pago.
                                </p>
                            )}
                            <InputError message={errors.photographer} />
                        </>
                    )}
                </Form>
                <RejectDialog
                    id={`photographer-${photographer.id}`}
                    title={`Rechazar la postulación de ${photographer.displayName}`}
                    action={PhotographerVerificationController.reject.form(
                        photographer.id,
                    )}
                    placeholder="El documento no coincide con el titular de la cuenta de pago."
                />
            </div>
        </li>
    );
}

Verifications.layout = {
    breadcrumbs: [{ title: 'Verificaciones', href: index() }],
};
