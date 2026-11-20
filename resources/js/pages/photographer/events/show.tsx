import { Form, Head, Link } from '@inertiajs/react';
import {
    Check,
    Circle,
    GalleryHorizontalEnd,
    Trophy,
    Upload,
} from 'lucide-react';
import EnrollmentController from '@/actions/App/Http/Controllers/Photographer/EnrollmentController';
import PhotoUploadController from '@/actions/App/Http/Controllers/Photographer/PhotoUploadController';
import { FeeSplit } from '@/components/fee-split';
import InputError from '@/components/input-error';
import { PhotoCredit } from '@/components/photo/photo-credit';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { SponsoredBadge } from '@/components/sponsored-badge';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    formatBps,
    formatCop,
    formatDateTime,
    formatDeadline,
    formatEventDate,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import { edit as editPayoutAccount } from '@/routes/payout-account';
import { index, ranking, show } from '@/routes/photographer/events';
import { index as myPhotos } from '@/routes/photographer/photos';
import { edit as editPhotographerProfile } from '@/routes/photographer-profile';
import type { EnrollmentMode, EnrollmentStatus } from '@/types/events';
import type { Picture } from '@/types/media';

type EventPageProps = {
    event: {
        id: number;
        slug: string;
        name: string;
        sport: string;
        eventDate: string;
        city: string;
        venue: string;
        organizer: string;
        cover: Picture | null;
        /** Patrocinado (§3.6, 1.28): los competidores descargan gratis y él cobra por fuera. */
        sponsored: boolean;
    };
    rules: {
        photoPrice: number;
        packagePrice: number;
        /** null: sin preventa. */
        presalePackagePrice: number | null;
        /** ISO 8601; cierre de la preventa. */
        presaleEndsAt: string | null;
        platformFeeBps: number;
        organizerFeeBps: number;
        /** El compartido del evento máximo (§3.5, 1.27b); null: sin él. */
        maxSharedDiscountBps: number | null;
        enrollmentMode: EnrollmentMode;
        maxPhotographers: number | null;
        maxPhotosPerPhotographer: number | null;
        /** AAAA-MM-DD; cubre el día entero. */
        uploadDeadline: string;
        guidelines: string | null;
    } | null;
    enrollment: {
        /** ISO 8601; null mientras no haya reglas. */
        closesAt: string | null;
        isOpen: boolean;
        /** null: sin límite. */
        spotsLeft: number | null;
        isOwnEvent: boolean;
        /** null: no está inscrito. */
        status: EnrollmentStatus | null;
        rejectionReason: string | null;
        canWithdraw: boolean;
        /** El compartido máximo que aceptó; null: ninguno. */
        sharedDiscountBps: number | null;
        /** El organizador lo activó o lo subió: sin aceptarlo no sube fotos. */
        needsSharedDiscount: boolean;
        /** El superadmin cambió el modo del evento después de que se inscribió (1.28). */
        needsSponsored: boolean;
        /** En el patrocinado, las descargas de sus fotos; null en los demás. */
        downloads: number | null;
    };
    /** Lo que pide el admin para verificar al fotógrafo. */
    verification: {
        verified: boolean;
        hasProfile: boolean;
        hasIdentity: boolean;
        hasPayoutAccount: boolean;
        /** Tiene perfil, documento y cuenta de pago: puede enviar su postulación. */
        ready: boolean;
        /** Envió su postulación a revisión. */
        submitted: boolean;
    };
};

/**
 * Evento para el fotógrafo (Photographer\EventController@show): lo que debe
 * saber antes de inscribirse (fechas, cupos, reparto e instrucciones) y su
 * inscripción. Solo se inscriben los fotógrafos verificados.
 */
export default function PhotographerEventPage({
    event,
    rules,
    enrollment,
    verification,
}: EventPageProps) {
    return (
        <>
            <Head title={event.name} />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-4">
                    {event.cover && (
                        <figure className="grid gap-2">
                            <ResponsiveImage
                                picture={event.cover}
                                sizes="(min-width: 1024px) 768px, 100vw"
                                className="aspect-[3/2] w-full rounded-lg object-cover"
                            />
                            <PhotoCredit credit={event.cover.credit} />
                        </figure>
                    )}
                    <div className="grid gap-1">
                        <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                            {event.name}
                        </h1>
                        <p className="text-muted-foreground">
                            {event.sport} ·{' '}
                            <span className="first-letter:uppercase">
                                {formatEventDate(event.eventDate)}
                            </span>{' '}
                            · {event.venue}, {event.city}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            Organiza {event.organizer}
                        </p>
                        {event.sponsored && (
                            <SponsoredBadge className="mt-1 justify-self-start" />
                        )}
                    </div>
                </header>

                <EnrollmentPanel
                    event={event}
                    rules={rules}
                    enrollment={enrollment}
                    verification={verification}
                />

                {rules && (
                    <>
                        <section className="grid gap-4">
                            <h2 className="font-display text-lg font-bold font-stretch-semi-expanded">
                                Reglas para fotógrafos
                            </h2>
                            <dl className="grid gap-4 rounded-lg border bg-card p-4 sm:grid-cols-2">
                                {enrollment.closesAt && (
                                    <Detail
                                        label="Cierre de inscripciones"
                                        value={formatDeadline(
                                            enrollment.closesAt,
                                        )}
                                    />
                                )}
                                <Detail
                                    label="Límite para subir fotos"
                                    value={formatEventDate(
                                        rules.uploadDeadline,
                                    )}
                                />
                                <Detail
                                    label="Fotógrafos"
                                    value={
                                        rules.maxPhotographers === null
                                            ? 'Sin límite'
                                            : `${rules.maxPhotographers} en total · ${enrollment.spotsLeft} ${enrollment.spotsLeft === 1 ? 'libre' : 'libres'}`
                                    }
                                />
                                <Detail
                                    label="Fotos por fotógrafo"
                                    value={
                                        rules.maxPhotosPerPhotographer === null
                                            ? 'Sin límite'
                                            : `Hasta ${rules.maxPhotosPerPhotographer.toLocaleString('es-CO')}`
                                    }
                                />
                                <Detail
                                    label="Inscripción"
                                    value={
                                        rules.enrollmentMode === 'approval'
                                            ? 'El organizador aprueba a cada fotógrafo'
                                            : 'Inmediata, mientras haya cupo'
                                    }
                                />
                                {event.sponsored ? (
                                    <Detail
                                        label="Precios"
                                        value="Gratis para los competidores: el organizador pagó las fotos"
                                    />
                                ) : (
                                    <Detail
                                        label="Precios"
                                        value={`Foto ${formatCop(rules.photoPrice)} · Paquete ${formatCop(rules.packagePrice)}`}
                                    />
                                )}
                                {!event.sponsored &&
                                    rules.presalePackagePrice !== null &&
                                    rules.presaleEndsAt && (
                                        <Detail
                                            label="Preventa del paquete"
                                            value={`${formatCop(rules.presalePackagePrice)}, desde la primera foto hasta el ${formatDateTime(rules.presaleEndsAt)}`}
                                        />
                                    )}
                                {!event.sponsored &&
                                    rules.maxSharedDiscountBps !== null && (
                                        <Detail
                                            label="Descuento compartido"
                                            value={`Hasta ${formatBps(rules.maxSharedDiscountBps)}, entre tú y el organizador`}
                                        />
                                    )}
                            </dl>
                        </section>

                        {event.sponsored ? (
                            <section className="grid gap-4">
                                <h2 className="font-display text-lg font-bold font-stretch-semi-expanded">
                                    Cómo cobras en este evento
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {sponsoredTerms}
                                </p>
                            </section>
                        ) : (
                            <section className="grid gap-4">
                                <h2 className="font-display text-lg font-bold font-stretch-semi-expanded">
                                    Cómo se reparte una venta
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Sobre lo que queda después de la pasarela de
                                    pagos. En un paquete, la parte de los
                                    fotógrafos se reparte según cuántas fotos
                                    aportó cada uno.
                                    {rules.maxSharedDiscountBps !== null &&
                                        ` Con un cupón compartido del evento (hasta ${formatBps(rules.maxSharedDiscountBps)}), tú y el organizador ponen el descuento en proporción a lo que gana cada uno; la parte de la plataforma no cambia.`}
                                </p>
                                <FeeSplit
                                    price={rules.packagePrice}
                                    platformFeeBps={rules.platformFeeBps}
                                    organizerFeeBps={rules.organizerFeeBps}
                                    className="rounded-lg border bg-card p-4"
                                />
                            </section>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

/** Las condiciones del evento patrocinado (§3.6, 1.28). */
const sponsoredTerms =
    'Evento patrocinado: los competidores descargan sus fotos gratis y tú cobras por fuera, con el organizador. La plataforma no te paga por estas fotos. El evento recibe hasta las fotos que pagó el organizador, sumando las de todos los fotógrafos.';

function Detail({ label, value }: { label: string; value: string }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="font-medium first-letter:uppercase">{value}</dd>
        </div>
    );
}

/**
 * Qué puede hacer el fotógrafo ahora: completar su verificación, leer las
 * instrucciones e inscribirse, o ver en qué va su inscripción.
 */
function EnrollmentPanel({
    event,
    rules,
    enrollment,
    verification,
}: EventPageProps) {
    if (enrollment.status === 'approved') {
        return (
            <div className="grid gap-4">
                {enrollment.needsSponsored && (
                    <SponsoredTermsNotice
                        slug={event.slug}
                        sponsored={event.sponsored}
                    />
                )}
                {enrollment.needsSharedDiscount && rules && (
                    <SharedDiscountNotice slug={event.slug} rules={rules} />
                )}
                <StatusNotice tone="success" title="Estás inscrito">
                    Puedes tomar fotos en el evento y subirlas hasta el{' '}
                    {rules ? formatEventDate(rules.uploadDeadline) : ''}.
                </StatusNotice>
                {enrollment.downloads !== null && (
                    <p className="rounded-lg border bg-card p-4 text-sm">
                        Descargas de tus fotos:{' '}
                        <span className="text-figure font-medium">
                            {enrollment.downloads.toLocaleString('es-CO')}
                        </span>
                        <span className="block text-muted-foreground">
                            Los competidores las descargan gratis; tú cobras con
                            el organizador.
                        </span>
                    </p>
                )}
                <div className="flex flex-col gap-2 sm:flex-row">
                    <Button asChild size="lg" className="h-11">
                        <Link href={PhotoUploadController.create(event.slug)}>
                            <Upload aria-hidden />
                            Subir fotos
                        </Link>
                    </Button>
                    <Button
                        asChild
                        size="lg"
                        variant="outline"
                        className="h-11"
                    >
                        <Link href={ranking(event.slug)}>
                            <Trophy aria-hidden />
                            Ranking del evento
                        </Link>
                    </Button>
                    <Button
                        asChild
                        size="lg"
                        variant="outline"
                        className="h-11"
                    >
                        <Link href={myPhotos({ query: { event: event.id } })}>
                            <GalleryHorizontalEnd aria-hidden />
                            Mis fotos
                        </Link>
                    </Button>
                </div>
                {rules?.guidelines && <Guidelines text={rules.guidelines} />}
                {enrollment.canWithdraw && (
                    <WithdrawDialog slug={event.slug} approved />
                )}
            </div>
        );
    }

    if (enrollment.status === 'pending') {
        return (
            <div className="grid gap-4">
                {enrollment.needsSponsored && (
                    <SponsoredTermsNotice
                        slug={event.slug}
                        sponsored={event.sponsored}
                    />
                )}
                {enrollment.needsSharedDiscount && rules && (
                    <SharedDiscountNotice slug={event.slug} rules={rules} />
                )}
                <StatusNotice
                    tone="warning"
                    title="Tu solicitud está en revisión"
                >
                    El organizador aprueba a cada fotógrafo. Te escribimos
                    cuando decida.
                </StatusNotice>
                {enrollment.canWithdraw && (
                    <WithdrawDialog slug={event.slug} approved={false} />
                )}
            </div>
        );
    }

    if (enrollment.status === 'rejected') {
        return (
            <StatusNotice
                tone="error"
                title="El organizador no aprobó tu inscripción"
            >
                {enrollment.rejectionReason
                    ? `Motivo: ${enrollment.rejectionReason}`
                    : 'Puedes inscribirte en otros eventos.'}
            </StatusNotice>
        );
    }

    if (!verification.verified) {
        return <VerificationSteps verification={verification} />;
    }

    if (!enrollment.isOpen || rules === null) {
        return (
            <StatusNotice tone="warning" title="Las inscripciones cerraron">
                Este evento ya no recibe fotógrafos.
            </StatusNotice>
        );
    }

    const autoApproved =
        enrollment.isOwnEvent || rules.enrollmentMode === 'open';

    if (autoApproved && enrollment.spotsLeft === 0) {
        return (
            <StatusNotice tone="warning" title="No quedan cupos">
                Si un fotógrafo deja su lugar antes del cierre, puedes
                inscribirte.
            </StatusNotice>
        );
    }

    return (
        <Form
            {...EnrollmentController.store.form(event.slug)}
            options={{ preserveScroll: true }}
            className="grid gap-4 rounded-lg border bg-card p-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-1">
                        <h2 className="font-display text-lg font-bold font-stretch-semi-expanded">
                            {autoApproved
                                ? 'Inscríbete al evento'
                                : 'Pide tu cupo'}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {autoApproved
                                ? 'Quedas inscrito al instante.'
                                : 'El organizador revisa tu solicitud y te avisamos por correo.'}{' '}
                            Las inscripciones cierran el{' '}
                            {enrollment.closesAt &&
                                formatDeadline(enrollment.closesAt)}
                            .
                        </p>
                    </div>

                    {rules.guidelines && (
                        <>
                            <Guidelines text={rules.guidelines} />
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="accept_guidelines"
                                    name="accept_guidelines"
                                    value="1"
                                    required
                                    aria-invalid={
                                        errors.accept_guidelines
                                            ? true
                                            : undefined
                                    }
                                    className="mt-0.5"
                                />
                                <Label
                                    htmlFor="accept_guidelines"
                                    className="leading-snug"
                                >
                                    Leí las instrucciones y las voy a cumplir
                                </Label>
                            </div>
                            <InputError message={errors.accept_guidelines} />
                        </>
                    )}

                    {rules.maxSharedDiscountBps !== null &&
                        !enrollment.isOwnEvent && (
                            <>
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="accept_shared_discount"
                                        name="accept_shared_discount"
                                        value="1"
                                        required
                                        aria-invalid={
                                            errors.accept_shared_discount
                                                ? true
                                                : undefined
                                        }
                                        className="mt-0.5"
                                    />
                                    <Label
                                        htmlFor="accept_shared_discount"
                                        className="leading-snug"
                                    >
                                        Acepto que los cupones del organizador
                                        bajen el precio de mis fotos hasta{' '}
                                        {formatBps(rules.maxSharedDiscountBps)},
                                        y poner el descuento con él en
                                        proporción a lo que ganamos
                                    </Label>
                                </div>
                                <InputError
                                    message={errors.accept_shared_discount}
                                />
                            </>
                        )}

                    {event.sponsored && (
                        <>
                            <p className="rounded-lg border bg-muted/40 p-4 text-sm">
                                {sponsoredTerms}
                            </p>
                            {!enrollment.isOwnEvent && (
                                <>
                                    <div className="flex items-start gap-3">
                                        <Checkbox
                                            id="accept_sponsored"
                                            name="accept_sponsored"
                                            value="1"
                                            required
                                            aria-invalid={
                                                errors.accept_sponsored
                                                    ? true
                                                    : undefined
                                            }
                                            className="mt-0.5"
                                        />
                                        <Label
                                            htmlFor="accept_sponsored"
                                            className="leading-snug"
                                        >
                                            Acepto cobrar mis fotos de este
                                            evento por fuera, con el organizador
                                        </Label>
                                    </div>
                                    <InputError
                                        message={errors.accept_sponsored}
                                    />
                                </>
                            )}
                        </>
                    )}

                    <InputError message={errors.enrollment} />

                    <Button
                        disabled={processing}
                        className="h-12 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                    >
                        {autoApproved ? 'Inscribirme' : 'Enviar solicitud'}
                    </Button>
                </>
            )}
        </Form>
    );
}

/**
 * El organizador activó o subió el compartido del evento (§3.5, 1.27b):
 * mientras no lo acepte, no sube fotos.
 */
function SharedDiscountNotice({
    slug,
    rules,
}: {
    slug: string;
    rules: NonNullable<EventPageProps['rules']>;
}) {
    const max = formatBps(rules.maxSharedDiscountBps ?? 0);

    return (
        <StatusNotice tone="warning" title="Acepta el descuento compartido">
            <p>
                El organizador fijó un descuento compartido de hasta {max}: sus
                cupones pueden bajar el precio de tus fotos hasta eso, y tú y él
                ponen el descuento en proporción a lo que gana cada uno. La
                parte de la plataforma no cambia. Mientras no lo aceptes, no
                puedes subir fotos.
            </p>
            <Form
                {...EnrollmentController.acceptSharedDiscount.form(slug)}
                options={{ preserveScroll: true }}
                className="mt-3 grid gap-2"
            >
                {({ processing, errors }) => (
                    <>
                        <Button
                            disabled={processing}
                            className="h-11 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                        >
                            Aceptar hasta {max}
                        </Button>
                        <InputError message={errors.shared_discount} />
                    </>
                )}
            </Form>
        </StatusNotice>
    );
}

/**
 * El superadmin cambió el modo del evento después de que se inscribió
 * (§3.6, 1.28): mientras no acepte las condiciones nuevas, no sube fotos.
 */
function SponsoredTermsNotice({
    slug,
    sponsored,
}: {
    slug: string;
    sponsored: boolean;
}) {
    return (
        <StatusNotice tone="warning" title="Acepta las condiciones nuevas">
            <p>
                {sponsored
                    ? 'Este evento ahora es patrocinado: el organizador paga las fotos de todos los competidores, que las descargan gratis, y tú cobras por fuera, con el organizador.'
                    : 'Este evento ya no es patrocinado: los competidores compran sus fotos y tú ganas por tus ventas, como en cualquier evento.'}{' '}
                Mientras no las aceptes, no puedes subir fotos.
            </p>
            <Form
                {...EnrollmentController.acceptSponsoredTerms.form(slug)}
                options={{ preserveScroll: true }}
                className="mt-3"
            >
                {({ processing }) => (
                    <Button
                        disabled={processing}
                        className="h-11 w-full sm:h-9 sm:w-auto"
                    >
                        Aceptar condiciones nuevas
                    </Button>
                )}
            </Form>
        </StatusNotice>
    );
}

function Guidelines({ text }: { text: string }) {
    return (
        <section className="grid gap-2 rounded-lg border bg-muted/40 p-4">
            <h3 className="text-sm font-medium">
                Instrucciones del organizador
            </h3>
            <p className="text-sm whitespace-pre-line">{text}</p>
        </section>
    );
}

/** Lo que pide el admin para verificar, con enlace a cada paso. */
function VerificationSteps({
    verification,
}: {
    verification: EventPageProps['verification'];
}) {
    const steps = [
        {
            done: verification.hasProfile && verification.hasIdentity,
            label: 'Completa tu perfil de fotógrafo, con tu celular y tu documento',
            href: editPhotographerProfile(),
        },
        {
            done: verification.hasPayoutAccount,
            label: 'Registra la cuenta donde recibes tus pagos',
            href: editPayoutAccount(),
        },
        {
            done: verification.submitted,
            label: 'Envía tu postulación a revisión',
            href: editPhotographerProfile(),
        },
        {
            done: false,
            label: 'Espera a que revisemos tus datos: te avisamos por correo',
            href: null,
        },
    ];

    return (
        <StatusNotice
            tone="warning"
            title="Para inscribirte, primero verificamos tu identidad"
        >
            <p>
                Solo los fotógrafos verificados toman fotos en los eventos.
                {verification.submitted &&
                    ' Ya enviaste tu postulación: estamos revisando tus datos.'}
            </p>
            <ol className="mt-3 grid gap-2">
                {steps.map((step) => (
                    <li key={step.label} className="flex items-start gap-2">
                        {step.done ? (
                            <Check
                                aria-label="Listo"
                                className="mt-0.5 size-4 shrink-0 text-success-foreground"
                            />
                        ) : (
                            <Circle
                                aria-label="Pendiente"
                                className="mt-0.5 size-4 shrink-0"
                            />
                        )}
                        {step.href && !step.done ? (
                            <Link
                                href={step.href}
                                className="text-foreground underline underline-offset-4"
                            >
                                {step.label}
                            </Link>
                        ) : (
                            <span className={cn(step.done && 'line-through')}>
                                {step.label}
                            </span>
                        )}
                    </li>
                ))}
            </ol>
        </StatusNotice>
    );
}

function WithdrawDialog({
    slug,
    approved,
}: {
    slug: string;
    approved: boolean;
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="ghost" className="h-11 w-fit sm:h-9">
                    {approved ? 'Dejar mi cupo' : 'Cancelar solicitud'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {approved ? '¿Dejar tu cupo?' : '¿Cancelar tu solicitud?'}
                </DialogTitle>
                <DialogDescription>
                    {approved
                        ? 'Otro fotógrafo puede tomar tu lugar.'
                        : 'El organizador ya no la verá.'}{' '}
                    Puedes volver a inscribirte mientras las inscripciones sigan
                    abiertas.
                </DialogDescription>
                <Form {...EnrollmentController.destroy.form(slug)}>
                    {({ processing, errors }) => (
                        <div className="grid gap-4">
                            <InputError message={errors.enrollment} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Volver
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {approved
                                        ? 'Dejar mi cupo'
                                        : 'Cancelar solicitud'}
                                </Button>
                            </DialogFooter>
                        </div>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

PhotographerEventPage.layout = (props: EventPageProps) => ({
    breadcrumbs: [
        { title: 'Eventos', href: index() },
        { title: props.event.name, href: show(props.event.slug) },
    ],
});
