import { Form, Head } from '@inertiajs/react';
import { CalendarClock, Hand, Lock, UserCheck, Users, Zap } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import EventRulesController from '@/actions/App/Http/Controllers/Organizer/EventRulesController';
import { FrameCorners } from '@/components/brand/frame-corners';
import { EventStatusBadge } from '@/components/event-status-badge';
import { EventTabs } from '@/components/event-tabs';
import { FeeSplit } from '@/components/fee-split';
import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
import { OpenSalesCard } from '@/components/open-sales-card';
import type { SalesOpeningMode } from '@/components/open-sales-card';
import { PercentInput } from '@/components/percent-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatBps, formatCop, formatEventDate } from '@/lib/format';
import { edit, index } from '@/routes/organizer/events';
import { edit as editRules } from '@/routes/organizer/events/rules';
import { open as openSales } from '@/routes/organizer/events/sales';
import type {
    EnrollmentMode,
    EventFees,
    EventRules,
    EventStatus,
} from '@/types/events';

const GUIDELINES_MAX = 5000;

const enrollmentOptions: {
    value: EnrollmentMode;
    title: string;
    description: string;
    icon: LucideIcon;
}[] = [
    {
        value: 'open',
        title: 'Abierta',
        description:
            'Cualquier fotógrafo se inscribe al instante, mientras haya cupo.',
        icon: Users,
    },
    {
        value: 'approval',
        title: 'Con aprobación',
        description: 'Tú apruebas o rechazas a cada fotógrafo que se inscribe.',
        icon: UserCheck,
    },
];

type RulesPageProps = {
    event: {
        id: number;
        name: string;
        status: EventStatus;
        /** AAAA-MM-DD */
        eventDate: string;
        /** ISO 8601; null si el evento no tiene hora de inicio. */
        startsAt: string | null;
        /** Sin dorsales no se pide su rango (1.23). */
        usesBibs: boolean;
        sponsored: boolean;
    };
    rules: EventRules | null;
    fees: EventFees;
    watermarkDefault: string;
    /** El cupo de fotógrafos no baja de los ya aprobados. */
    approvedPhotographers: number;
    /** La tarjeta «Apertura de ventas» (1.33). */
    salesOpening: {
        mode: SalesOpeningMode;
        /** ISO 8601; null en la inmediata o en la manual sin abrir. */
        opensAt: string | null;
        opened: boolean;
        canOpen: boolean;
    };
};

const salesOpeningOptions: {
    value: SalesOpeningMode;
    title: string;
    description: string;
    icon: LucideIcon;
}[] = [
    {
        value: 'immediate',
        title: 'Inmediata',
        description: 'Cada foto se vende apenas está lista.',
        icon: Zap,
    },
    {
        value: 'scheduled',
        title: 'Programada',
        description: 'Abren solas a la fecha y hora que elijas.',
        icon: CalendarClock,
    },
    {
        value: 'manual',
        title: 'Manual',
        description:
            'Tú las abres con un botón, cuando los fotógrafos terminen de subir.',
        icon: Hand,
    },
];

/** El día anterior a una fecha AAAA-MM-DD. */
function dayBefore(date: string): string {
    const day = new Date(`${date}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() - 1);

    return day.toISOString().slice(0, 10);
}

/**
 * Reglas del evento (EventRulesController): precios, comisión del
 * organizador, inscripción, cupos, fechas, dorsales, marca de agua e
 * instrucciones para los fotógrafos.
 */
export default function EventRulesPage({
    event,
    rules,
    fees,
    watermarkDefault,
    approvedPhotographers,
    salesOpening,
}: RulesPageProps) {
    const lastEnrollmentDay = dayBefore(event.eventDate);

    const [packagePrice, setPackagePrice] = useState(
        rules?.packagePrice ?? null,
    );
    const [presalePrice, setPresalePrice] = useState(
        rules?.presalePackagePrice ?? null,
    );
    const [uploadDeadline, setUploadDeadline] = useState(
        rules?.uploadDeadline ?? '',
    );
    const [uploadDeadlineTime, setUploadDeadlineTime] = useState(
        rules?.uploadDeadlineTime ?? '',
    );
    const [organizerFeeBps, setOrganizerFeeBps] = useState(
        rules?.organizerFeeBps ?? null,
    );
    const [guidelines, setGuidelines] = useState(rules?.guidelines ?? '');
    const [openingMode, setOpeningMode] = useState<SalesOpeningMode>(
        rules?.salesOpening ?? 'immediate',
    );
    const openingLocked = rules?.salesOpeningLocked ?? false;

    // La preventa cierra entre el inicio del evento y el cierre de la subida.
    // Las horas llegan en hora de Colombia, igual que el campo.
    const presaleEndsMin =
        event.startsAt?.slice(0, 16) ?? `${event.eventDate}T00:00`;
    const presaleEndsMax = uploadDeadline
        ? `${uploadDeadline}T${uploadDeadlineTime || '23:59'}`
        : undefined;

    return (
        <>
            <Head title={`Reglas · ${event.name}`} />

            <div className="flex w-full max-w-2xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-3">
                    <EventStatusBadge status={event.status} />
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {event.name}
                    </h1>
                </header>

                <EventTabs
                    eventId={event.id}
                    current="rules"
                    status={event.status}
                    usesBibs={event.usesBibs}
                    sponsored={event.sponsored}
                    rulesMissing={rules === null}
                />

                {/* Fuera del formulario: su diálogo envía otro formulario (1.33). */}
                <OpenSalesCard
                    form={openSales.form(event.id)}
                    mode={salesOpening.mode}
                    opensAt={salesOpening.opensAt}
                    opened={salesOpening.opened}
                    canOpen={salesOpening.canOpen}
                />

                <Form
                    {...EventRulesController.update.form(event.id)}
                    options={{ preserveScroll: true }}
                    className="grid gap-10"
                >
                    {({ processing, errors }) => (
                        <>
                            <Fieldset
                                legend="Precios"
                                hint="En pesos, sin decimales. El paquete trae todas las fotos de un dorsal."
                            >
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <Field
                                        id="photo_price"
                                        label="Foto suelta"
                                        hint={`Desde ${formatCop(fees.minimumPrices.photo)}.`}
                                        error={errors.photo_price}
                                    >
                                        <MoneyInput
                                            id="photo_price"
                                            name="photo_price"
                                            defaultValue={rules?.photoPrice}
                                            required
                                            placeholder="12.000"
                                            aria-describedby="photo_price-hint"
                                            aria-invalid={
                                                errors.photo_price
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 sm:h-9"
                                        />
                                    </Field>
                                    <Field
                                        id="package_price"
                                        label="Paquete"
                                        hint={`Desde ${formatCop(fees.minimumPrices.package)}.`}
                                        error={errors.package_price}
                                    >
                                        <MoneyInput
                                            id="package_price"
                                            name="package_price"
                                            defaultValue={rules?.packagePrice}
                                            onValueChange={setPackagePrice}
                                            required
                                            placeholder="45.000"
                                            aria-describedby="package_price-hint"
                                            aria-invalid={
                                                errors.package_price
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 sm:h-9"
                                        />
                                    </Field>
                                    {/* Con menos fotos, sus sueltas salen más baratas (1.40). */}
                                    <Field
                                        id="package_min_photos"
                                        label="Paquete desde"
                                        hint="Fotos que necesita un competidor para que se le ofrezca el paquete. Con menos, compra sus fotos sueltas. En la preventa basta una."
                                        error={errors.package_min_photos}
                                    >
                                        <Input
                                            id="package_min_photos"
                                            name="package_min_photos"
                                            type="number"
                                            inputMode="numeric"
                                            min={1}
                                            max={20}
                                            defaultValue={
                                                rules?.packageMinPhotos ?? 4
                                            }
                                            required
                                            aria-describedby="package_min_photos-hint"
                                            aria-invalid={
                                                errors.package_min_photos
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 font-mono tabular-nums sm:h-9"
                                        />
                                    </Field>
                                </div>
                            </Fieldset>

                            <Fieldset
                                legend="Preventa del paquete"
                                hint="Opcional. Abre sola con la primera foto del evento y dura hasta la hora que elijas o, si no eliges ninguna, hasta que cierra la subida: mientras los fotógrafos siguen subiendo, el paquete sale más barato. Solo lo compra quien ya tiene fotos. Después rige el precio normal."
                            >
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <Field
                                        id="presale_package_price"
                                        label="Precio de preventa"
                                        hint={`Menor que el paquete, desde ${formatCop(fees.minimumPrices.package)} y no menos que una foto suelta. Vacío: sin preventa.`}
                                        error={errors.presale_package_price}
                                    >
                                        <MoneyInput
                                            id="presale_package_price"
                                            name="presale_package_price"
                                            defaultValue={
                                                rules?.presalePackagePrice ??
                                                undefined
                                            }
                                            onValueChange={setPresalePrice}
                                            placeholder="35.000"
                                            aria-describedby="presale_package_price-hint"
                                            aria-invalid={
                                                errors.presale_package_price
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 sm:h-9"
                                        />
                                    </Field>
                                    {openingMode !== 'immediate' ? (
                                        // Con apertura programada o manual, la preventa termina al abrir las ventas (1.33).
                                        <p className="self-end text-sm text-muted-foreground">
                                            La preventa termina cuando abran las
                                            ventas.
                                        </p>
                                    ) : (
                                        <Field
                                            id="presale_ends_at"
                                            label="Cierre de la preventa"
                                            hint="Opcional. Si lo dejas vacío, la preventa dura hasta el cierre de la subida."
                                            error={errors.presale_ends_at}
                                        >
                                            {/* Sin precio de preventa no hay preventa que cerrar: deshabilitado, no se envía. */}
                                            <Input
                                                id="presale_ends_at"
                                                name="presale_ends_at"
                                                type="datetime-local"
                                                min={presaleEndsMin}
                                                max={presaleEndsMax}
                                                defaultValue={
                                                    rules?.presaleEndsAt ?? ''
                                                }
                                                disabled={presalePrice === null}
                                                aria-describedby="presale_ends_at-hint"
                                                aria-invalid={
                                                    errors.presale_ends_at
                                                        ? true
                                                        : undefined
                                                }
                                                className="h-11 font-mono tabular-nums sm:h-9"
                                            />
                                        </Field>
                                    )}
                                </div>
                            </Fieldset>

                            <Fieldset
                                legend="Comisiones"
                                hint="Se calculan sobre lo que queda de cada venta después de la pasarela de pagos. El resto es para los fotógrafos."
                            >
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <div className="grid content-start gap-2">
                                        <p className="text-sm leading-none font-medium">
                                            Plataforma
                                        </p>
                                        <p className="flex h-11 items-center gap-2 rounded-md border border-dashed px-3 font-mono tabular-nums sm:h-9">
                                            <Lock
                                                aria-hidden
                                                className="size-4 text-muted-foreground"
                                            />
                                            {formatBps(fees.platformFeeBps)}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {fees.platformFeeLocked
                                                ? 'Quedó fija al publicar el evento.'
                                                : 'La fija la plataforma y queda fija al publicar.'}
                                        </p>
                                    </div>
                                    <Field
                                        id="organizer_fee_bps"
                                        label="Tu comisión"
                                        hint={`Puede ser 0%. Máximo ${formatBps(fees.maxOrganizerFeeBps)}.`}
                                        error={errors.organizer_fee_bps}
                                    >
                                        <PercentInput
                                            id="organizer_fee_bps"
                                            name="organizer_fee_bps"
                                            defaultBps={rules?.organizerFeeBps}
                                            onBpsChange={setOrganizerFeeBps}
                                            required
                                            placeholder="5"
                                            aria-describedby="organizer_fee_bps-hint"
                                            aria-invalid={
                                                errors.organizer_fee_bps
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 sm:h-9"
                                        />
                                    </Field>
                                </div>
                                {packagePrice !== null && packagePrice > 0 && (
                                    <FeeSplit
                                        price={packagePrice}
                                        platformFeeBps={fees.platformFeeBps}
                                        organizerFeeBps={Math.min(
                                            organizerFeeBps ?? 0,
                                            10000 - fees.platformFeeBps,
                                        )}
                                        className="rounded-lg border bg-card p-4"
                                    />
                                )}
                            </Fieldset>

                            <Fieldset
                                legend="Descuento compartido"
                                hint="Opcional. Para el compartido del evento: tus cupones bajan el precio y tú y los fotógrafos ponen el descuento en proporción a lo que gana cada uno; la parte de la plataforma no cambia. Si lo activas o lo subes, los fotógrafos inscritos deben aceptarlo de nuevo para seguir subiendo fotos."
                            >
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <Field
                                        id="max_shared_discount_bps"
                                        label="Descuento compartido máximo"
                                        hint={`Hasta ${formatBps(fees.maxSharedDiscountBps)}. Vacío: sin compartido del evento.`}
                                        error={errors.max_shared_discount_bps}
                                    >
                                        <PercentInput
                                            id="max_shared_discount_bps"
                                            name="max_shared_discount_bps"
                                            defaultBps={
                                                rules?.maxSharedDiscountBps
                                            }
                                            placeholder="10"
                                            aria-describedby="max_shared_discount_bps-hint"
                                            aria-invalid={
                                                errors.max_shared_discount_bps
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 sm:h-9"
                                        />
                                    </Field>
                                </div>
                            </Fieldset>

                            <fieldset className="grid gap-2">
                                <legend className="mb-3 font-display text-lg font-bold font-stretch-semi-expanded">
                                    Inscripción de fotógrafos
                                </legend>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {enrollmentOptions.map((option) => (
                                        <label
                                            key={option.value}
                                            className="group relative flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:border-foreground/40 has-checked:border-foreground has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                                        >
                                            <FrameCorners
                                                size={10}
                                                className="absolute -inset-1 opacity-0 group-has-checked:opacity-100"
                                            />
                                            <input
                                                type="radio"
                                                name="enrollment_mode"
                                                value={option.value}
                                                defaultChecked={
                                                    (rules?.enrollmentMode ??
                                                        'open') === option.value
                                                }
                                                required
                                                className="sr-only"
                                            />
                                            <option.icon
                                                aria-hidden
                                                className="mt-0.5 size-5 shrink-0 text-muted-foreground group-has-checked:text-foreground"
                                            />
                                            <span className="grid gap-1">
                                                <span className="text-sm font-medium">
                                                    {option.title}
                                                </span>
                                                <span className="text-sm text-muted-foreground">
                                                    {option.description}
                                                </span>
                                            </span>
                                        </label>
                                    ))}
                                </div>
                                <InputError message={errors.enrollment_mode} />
                            </fieldset>

                            <Fieldset
                                legend="Cupos"
                                hint="Déjalos vacíos si no quieres límite."
                            >
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <Field
                                        id="max_photographers"
                                        label="Fotógrafos"
                                        hint={
                                            approvedPhotographers > 0
                                                ? `Ya hay ${approvedPhotographers} ${approvedPhotographers === 1 ? 'fotógrafo aprobado' : 'fotógrafos aprobados'}: el cupo no puede ser menor.`
                                                : undefined
                                        }
                                        error={errors.max_photographers}
                                    >
                                        <Input
                                            id="max_photographers"
                                            name="max_photographers"
                                            type="number"
                                            inputMode="numeric"
                                            min={Math.max(
                                                1,
                                                approvedPhotographers,
                                            )}
                                            max={1000}
                                            defaultValue={
                                                rules?.maxPhotographers ?? ''
                                            }
                                            placeholder="Sin límite"
                                            aria-describedby={
                                                approvedPhotographers > 0
                                                    ? 'max_photographers-hint'
                                                    : undefined
                                            }
                                            aria-invalid={
                                                errors.max_photographers
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 font-mono tabular-nums sm:h-9"
                                        />
                                    </Field>
                                    <Field
                                        id="max_photos_per_photographer"
                                        label="Fotos por fotógrafo"
                                        error={
                                            errors.max_photos_per_photographer
                                        }
                                    >
                                        <Input
                                            id="max_photos_per_photographer"
                                            name="max_photos_per_photographer"
                                            type="number"
                                            inputMode="numeric"
                                            min={1}
                                            max={100000}
                                            defaultValue={
                                                rules?.maxPhotosPerPhotographer ??
                                                ''
                                            }
                                            placeholder="Sin límite"
                                            aria-invalid={
                                                errors.max_photos_per_photographer
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 font-mono tabular-nums sm:h-9"
                                        />
                                    </Field>
                                </div>
                            </Fieldset>

                            <Fieldset
                                legend="Fechas"
                                hint={`El evento es el ${formatEventDate(event.eventDate)}. Cada fecha cubre el día completo, salvo que le pongas hora.`}
                            >
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <Field
                                        id="enrollment_deadline"
                                        label="Cierre de inscripciones"
                                        hint={`Hasta aquí se inscriben los fotógrafos. Vacío: el ${formatEventDate(lastEnrollmentDay)}.`}
                                        error={errors.enrollment_deadline}
                                    >
                                        <Input
                                            id="enrollment_deadline"
                                            name="enrollment_deadline"
                                            type="date"
                                            max={lastEnrollmentDay}
                                            defaultValue={
                                                rules?.enrollmentDeadline ?? ''
                                            }
                                            aria-describedby="enrollment_deadline-hint"
                                            aria-invalid={
                                                errors.enrollment_deadline
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 font-mono tabular-nums sm:h-9"
                                        />
                                    </Field>
                                    <Field
                                        id="upload_deadline"
                                        label="Límite para subir fotos"
                                        hint="Hora opcional. Sin hora, la subida cierra a la medianoche."
                                        error={
                                            errors.upload_deadline ??
                                            errors.upload_deadline_time
                                        }
                                    >
                                        <div className="grid grid-cols-[1fr_auto] gap-2">
                                            <Input
                                                id="upload_deadline"
                                                name="upload_deadline"
                                                type="date"
                                                min={event.eventDate}
                                                value={uploadDeadline}
                                                onChange={(e) =>
                                                    setUploadDeadline(
                                                        e.target.value,
                                                    )
                                                }
                                                required
                                                aria-describedby="upload_deadline-hint"
                                                aria-invalid={
                                                    errors.upload_deadline
                                                        ? true
                                                        : undefined
                                                }
                                                className="h-11 font-mono tabular-nums sm:h-9"
                                            />
                                            <Input
                                                name="upload_deadline_time"
                                                type="time"
                                                aria-label="Hora de cierre de la subida"
                                                value={uploadDeadlineTime}
                                                onChange={(e) =>
                                                    setUploadDeadlineTime(
                                                        e.target.value,
                                                    )
                                                }
                                                aria-describedby="upload_deadline-hint"
                                                aria-invalid={
                                                    errors.upload_deadline_time
                                                        ? true
                                                        : undefined
                                                }
                                                className="h-11 w-32 font-mono tabular-nums sm:h-9"
                                            />
                                        </div>
                                    </Field>
                                    <Field
                                        id="sales_end_at"
                                        label="Fin de ventas"
                                        hint="Hora opcional. Vacío: las fotos siguen a la venta."
                                        error={
                                            errors.sales_end_at ??
                                            errors.sales_end_time
                                        }
                                    >
                                        <div className="grid grid-cols-[1fr_auto] gap-2">
                                            <Input
                                                id="sales_end_at"
                                                name="sales_end_at"
                                                type="date"
                                                min={event.eventDate}
                                                defaultValue={
                                                    rules?.salesEndAt ?? ''
                                                }
                                                aria-describedby="sales_end_at-hint"
                                                aria-invalid={
                                                    errors.sales_end_at
                                                        ? true
                                                        : undefined
                                                }
                                                className="h-11 font-mono tabular-nums sm:h-9"
                                            />
                                            <Input
                                                name="sales_end_time"
                                                type="time"
                                                aria-label="Hora del fin de ventas"
                                                defaultValue={
                                                    rules?.salesEndTime ?? ''
                                                }
                                                aria-describedby="sales_end_at-hint"
                                                aria-invalid={
                                                    errors.sales_end_time
                                                        ? true
                                                        : undefined
                                                }
                                                className="h-11 w-32 font-mono tabular-nums sm:h-9"
                                            />
                                        </div>
                                    </Field>
                                </div>
                            </Fieldset>

                            <fieldset className="grid gap-4">
                                <legend className="mb-1 font-display text-lg font-bold font-stretch-semi-expanded">
                                    Apertura de ventas
                                </legend>
                                <p className="text-sm text-muted-foreground">
                                    Antes de abrir, la página del evento avisa
                                    que estás preparando las fotos o, si hay
                                    preventa, solo vende el paquete en preventa.
                                    Abrir no cierra la subida y no se puede
                                    deshacer.
                                </p>
                                {openingLocked ? (
                                    <>
                                        <input
                                            type="hidden"
                                            name="sales_opening"
                                            value={openingMode}
                                        />
                                        <p className="flex items-center gap-2 rounded-md border border-dashed px-3 py-2 text-sm">
                                            <Lock
                                                aria-hidden
                                                className="size-4 text-muted-foreground"
                                            />
                                            Las ventas ya abrieron: no se cambia
                                            cómo abren.
                                        </p>
                                    </>
                                ) : (
                                    <div className="grid gap-3 sm:grid-cols-3">
                                        {salesOpeningOptions.map((option) => (
                                            <label
                                                key={option.value}
                                                className="group relative flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:border-foreground/40 has-checked:border-foreground has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                                            >
                                                <FrameCorners
                                                    size={10}
                                                    className="absolute -inset-1 opacity-0 group-has-checked:opacity-100"
                                                />
                                                <input
                                                    type="radio"
                                                    name="sales_opening"
                                                    value={option.value}
                                                    checked={
                                                        openingMode ===
                                                        option.value
                                                    }
                                                    onChange={() =>
                                                        setOpeningMode(
                                                            option.value,
                                                        )
                                                    }
                                                    className="sr-only"
                                                />
                                                <option.icon
                                                    aria-hidden
                                                    className="mt-0.5 size-5 shrink-0 text-muted-foreground group-has-checked:text-foreground"
                                                />
                                                <span className="grid gap-1">
                                                    <span className="text-sm font-medium">
                                                        {option.title}
                                                    </span>
                                                    <span className="text-sm text-muted-foreground">
                                                        {option.description}
                                                    </span>
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                )}
                                <InputError message={errors.sales_opening} />
                                {openingMode === 'scheduled' &&
                                    !openingLocked && (
                                        <div className="grid gap-6 sm:grid-cols-2">
                                            <Field
                                                id="sales_start_at"
                                                label="Abren el"
                                                hint="Fecha y hora, en hora de Colombia. Puede ser después del cierre de la subida."
                                                error={errors.sales_start_at}
                                            >
                                                <Input
                                                    id="sales_start_at"
                                                    name="sales_start_at"
                                                    type="datetime-local"
                                                    min={presaleEndsMin}
                                                    defaultValue={
                                                        rules?.salesStartAt ??
                                                        ''
                                                    }
                                                    required
                                                    aria-describedby="sales_start_at-hint"
                                                    aria-invalid={
                                                        errors.sales_start_at
                                                            ? true
                                                            : undefined
                                                    }
                                                    className="h-11 font-mono tabular-nums sm:h-9"
                                                />
                                            </Field>
                                        </div>
                                    )}
                            </fieldset>

                            {/* Sin dorsales el servidor conserva el rango guardado (1.23). */}
                            {event.usesBibs && (
                                <Fieldset
                                    legend="Dorsales"
                                    hint="El rango de números del evento. Ayuda a descartar lecturas erróneas; déjalo vacío si aún no lo sabes. Sin el primero, empieza en 0. Si tus dorsales llevan ceros a la izquierda, escribe el primero como sale impreso (0001): así un 6 suelto de una pantaloneta no se toma como el 0006."
                                >
                                    <div className="grid grid-cols-2 gap-6">
                                        <Field
                                            id="bib_min"
                                            label="Primero"
                                            error={errors.bib_min}
                                        >
                                            <Input
                                                id="bib_min"
                                                name="bib_min"
                                                // Texto y no número: el navegador se comería los ceros de «0001».
                                                type="text"
                                                inputMode="numeric"
                                                pattern="[0-9]*"
                                                maxLength={6}
                                                autoComplete="off"
                                                defaultValue={
                                                    rules?.bibMin ?? ''
                                                }
                                                placeholder="1"
                                                aria-invalid={
                                                    errors.bib_min
                                                        ? true
                                                        : undefined
                                                }
                                                className="h-11 font-mono tabular-nums sm:h-9"
                                            />
                                        </Field>
                                        <Field
                                            id="bib_max"
                                            label="Último"
                                            error={errors.bib_max}
                                        >
                                            <Input
                                                id="bib_max"
                                                name="bib_max"
                                                type="text"
                                                inputMode="numeric"
                                                pattern="[0-9]*"
                                                maxLength={6}
                                                autoComplete="off"
                                                defaultValue={
                                                    rules?.bibMax ?? ''
                                                }
                                                placeholder="3000"
                                                aria-invalid={
                                                    errors.bib_max
                                                        ? true
                                                        : undefined
                                                }
                                                className="h-11 font-mono tabular-nums sm:h-9"
                                            />
                                        </Field>
                                    </div>
                                </Fieldset>
                            )}

                            <Field
                                id="watermark_text"
                                label="Texto de la marca de agua"
                                hint={`Vacío: «${watermarkDefault}».`}
                                error={errors.watermark_text}
                            >
                                <Input
                                    id="watermark_text"
                                    name="watermark_text"
                                    defaultValue={rules?.watermarkText ?? ''}
                                    maxLength={40}
                                    autoComplete="off"
                                    placeholder={watermarkDefault}
                                    aria-describedby="watermark_text-hint"
                                    aria-invalid={
                                        errors.watermark_text ? true : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                            </Field>

                            <Field
                                id="guidelines"
                                label="Instrucciones para los fotógrafos"
                                hint="Lo que deben saber y cumplir en tu evento. Lo leen antes de inscribirse. Los pagos los hace la plataforma según sus términos: no los incluyas aquí."
                                error={errors.guidelines}
                            >
                                <Textarea
                                    id="guidelines"
                                    name="guidelines"
                                    value={guidelines}
                                    onChange={(e) =>
                                        setGuidelines(e.target.value)
                                    }
                                    maxLength={GUIDELINES_MAX}
                                    rows={8}
                                    placeholder={
                                        'Usa el chaleco de prensa que entregamos en la hidratación.\nNo entres a la vía ni te atravieses a los corredores.\nSube solo fotos tomadas por ti.'
                                    }
                                    aria-describedby="guidelines-hint guidelines-count"
                                    aria-invalid={
                                        errors.guidelines ? true : undefined
                                    }
                                    className="min-h-40"
                                />
                                <p
                                    id="guidelines-count"
                                    className="justify-self-end text-exif text-muted-foreground tabular-nums"
                                >
                                    {guidelines.length} / {GUIDELINES_MAX}
                                </p>
                            </Field>

                            <Button
                                disabled={processing}
                                className="h-12 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                            >
                                Guardar reglas
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

function Fieldset({
    legend,
    hint,
    children,
}: {
    legend: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <fieldset className="grid gap-4">
            <legend className="mb-1 font-display text-lg font-bold font-stretch-semi-expanded">
                {legend}
            </legend>
            {hint && <p className="text-sm text-muted-foreground">{hint}</p>}
            {children}
        </fieldset>
    );
}

/**
 * Etiqueta, campo, ayuda (con id `{id}-hint`) y error. Alineado arriba: en
 * dos columnas, el vecino con ayuda no debe estirar este campo.
 */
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
            {hint && (
                <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                    {hint}
                </p>
            )}
            <InputError message={error} />
        </div>
    );
}

EventRulesPage.layout = (props: RulesPageProps) => ({
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        { title: props.event.name, href: edit(props.event.id) },
        { title: 'Reglas', href: editRules(props.event.id) },
    ],
});
