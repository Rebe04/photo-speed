import { Form, Head, Link } from '@inertiajs/react';
import { CircleCheck, CircleSlash, Clock, TicketPercent } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import EventCouponController from '@/actions/App/Http/Controllers/Organizer/EventCouponController';
import { EmptyState } from '@/components/empty-state';
import { EventStatusBadge } from '@/components/event-status-badge';
import { EventTabs } from '@/components/event-tabs';
import InputError from '@/components/input-error';
import { StatusNotice } from '@/components/status-notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatBps, formatCop, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { edit, index } from '@/routes/organizer/events';
import { index as couponsIndex } from '@/routes/organizer/events/coupons';
import { edit as editRules } from '@/routes/organizer/events/rules';
import type { EventStatus } from '@/types/events';

type Funding = 'organizer' | 'event_shared';

type Coupon = {
    id: number;
    code: string;
    funding: Funding;
    /** «5 %» o «$10.000». */
    value: string;
    startsAt: string | null;
    endsAt: string | null;
    maxUses: number | null;
    maxUsesPerBuyer: number;
    /** Código personal: solo para la compra de ese correo. */
    email: string | null;
    campaign: string | null;
    /** Órdenes pagadas con el código. */
    uses: number;
    /** Órdenes pendientes sin vencer, que apartan un uso. */
    reserved: number;
    /** El descuento que se dio en las órdenes pagadas. */
    discount: number;
    /** Lo que puso él de ese descuento. */
    cost: number;
    active: boolean;
    expired: boolean;
};

type Limits = {
    /** Su comisión: el tope del cupón del organizador. */
    organizerFeeBps: number;
    /** El compartido máximo de la regla del evento; null: sin compartido. */
    maxSharedBps: number | null;
    /** El que rige: el menor que aceptaron los fotógrafos con fotos. */
    sharedCapBps: number;
    /** Fotógrafos con fotos que todavía no aceptan el máximo actual. */
    pendingPhotographers: number;
    /** Un cupón no deja por pagar menos que esto. */
    minCharge: number;
};

type EventCouponsProps = {
    event: {
        id: number;
        name: string;
        status: EventStatus;
        usesBibs: boolean;
        sponsored: boolean;
    };
    coupons: Coupon[];
    limits: Limits;
};

const fundingLabels: Record<Funding, string> = {
    organizer: 'Del organizador',
    event_shared: 'Compartido del evento',
};

/**
 * Los cupones del organizador en su evento (EventCouponController, tarea
 * 1.27b, §3.5): el suyo, que pone él de su comisión, y el compartido del
 * evento, que pone con los fotógrafos. Ninguno toca la parte de la
 * plataforma. Un cupón no se edita: se desactiva y se crea otro.
 */
export default function EventCoupons({
    event,
    coupons,
    limits,
}: EventCouponsProps) {
    return (
        <>
            <Head title={`Cupones · ${event.name}`} />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-3">
                    <EventStatusBadge status={event.status} />
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {event.name}
                    </h1>
                </header>

                <EventTabs
                    eventId={event.id}
                    current="coupons"
                    status={event.status}
                    usesBibs={event.usesBibs}
                    sponsored={event.sponsored}
                />

                <p className="max-w-prose text-muted-foreground">
                    Códigos que el comprador escribe al pagar y que bajan el
                    total de su orden en este evento. Un uso cuenta cuando la
                    orden se paga; mientras está pendiente, lo aparta. La parte
                    de la plataforma no cambia: el descuento lo pones tú, o tú y
                    los fotógrafos.
                </p>

                <NewCoupon eventId={event.id} limits={limits} />

                <section className="grid gap-3">
                    <h2 className="font-semibold">Códigos</h2>
                    {coupons.length === 0 ? (
                        <EmptyState
                            icon={TicketPercent}
                            title="Todavía no hay cupones"
                            description="Cuando crees uno, aquí vas a ver sus usos y cuánto te costó."
                        />
                    ) : (
                        <ul className="divide-y rounded-lg border bg-card">
                            {coupons.map((coupon) => (
                                <CouponRow
                                    key={coupon.id}
                                    eventId={event.id}
                                    coupon={coupon}
                                />
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

function CouponRow({ eventId, coupon }: { eventId: number; coupon: Coupon }) {
    const uses =
        coupon.maxUses === null
            ? plural(coupon.uses, 'uso', 'usos')
            : `${coupon.uses} de ${plural(coupon.maxUses, 'uso', 'usos')}`;

    return (
        <li className="flex flex-col gap-3 p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="grid min-w-0 gap-1.5">
                    <p className="font-mono text-lg font-semibold break-all">
                        {coupon.code}
                    </p>
                    <div className="flex flex-wrap items-center gap-2">
                        <CouponStatus coupon={coupon} />
                        <Badge variant="secondary">{coupon.value}</Badge>
                        <Badge variant="outline">
                            {fundingLabels[coupon.funding]}
                        </Badge>
                    </div>
                </div>
                <div className="grid justify-items-end gap-0.5 text-right">
                    <p className="text-figure font-medium">
                        {formatCop(coupon.cost)}
                    </p>
                    <p className="text-exif text-muted-foreground">te costó</p>
                </div>
            </div>

            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt className="text-muted-foreground">Usos</dt>
                <dd>
                    {uses}
                    {coupon.reserved > 0 &&
                        ` · ${plural(coupon.reserved, 'apartado', 'apartados')}`}{' '}
                    · {plural(coupon.maxUsesPerBuyer, 'uso', 'usos')} por cuenta
                </dd>
                <dt className="text-muted-foreground">Descuento dado</dt>
                <dd className="text-figure">{formatCop(coupon.discount)}</dd>
                {(coupon.startsAt || coupon.endsAt) && (
                    <>
                        <dt className="text-muted-foreground">Vigencia</dt>
                        <dd>
                            {coupon.startsAt
                                ? `Desde el ${formatDateTime(coupon.startsAt)}`
                                : 'Desde ya'}
                            {coupon.endsAt &&
                                ` hasta el ${formatDateTime(coupon.endsAt)}`}
                        </dd>
                    </>
                )}
                {coupon.email && (
                    <>
                        <dt className="text-muted-foreground">Personal</dt>
                        <dd className="break-all">{coupon.email}</dd>
                    </>
                )}
                {coupon.campaign && (
                    <>
                        <dt className="text-muted-foreground">Campaña</dt>
                        <dd>{coupon.campaign}</dd>
                    </>
                )}
            </dl>

            <Form
                {...EventCouponController.update.form({
                    event: eventId,
                    coupon: coupon.id,
                })}
                options={{ preserveScroll: true }}
            >
                {({ processing }) => (
                    <>
                        <input
                            type="hidden"
                            name="active"
                            value={coupon.active ? '0' : '1'}
                        />
                        <Button
                            variant="outline"
                            size="sm"
                            className="h-11 sm:h-8"
                            disabled={processing}
                        >
                            {coupon.active ? 'Desactivar' : 'Activar'}
                        </Button>
                    </>
                )}
            </Form>
        </li>
    );
}

function CouponStatus({ coupon }: { coupon: Coupon }) {
    if (!coupon.active) {
        return (
            <Badge variant="outline" className="gap-1.5">
                <CircleSlash aria-hidden />
                Inactivo
            </Badge>
        );
    }

    if (coupon.expired) {
        return (
            <Badge variant="outline" className="gap-1.5">
                <Clock aria-hidden />
                Vencido
            </Badge>
        );
    }

    return (
        <Badge variant="outline" className="gap-1.5">
            <CircleCheck aria-hidden className="text-success-foreground" />
            Activo
        </Badge>
    );
}

/**
 * Crear un cupón. Sin código, el servidor genera uno. El del organizador
 * llega hasta su comisión y, en cada orden, no pasa de lo que gana en ella;
 * el compartido del evento, hasta el menor máximo que aceptaron los
 * fotógrafos con fotos.
 */
function NewCoupon({ eventId, limits }: { eventId: number; limits: Limits }) {
    const canOrganizer = limits.organizerFeeBps > 0;
    const canShared = limits.sharedCapBps > 0;
    const [funding, setFunding] = useState<Funding>(
        canOrganizer || !canShared ? 'organizer' : 'event_shared',
    );
    const [type, setType] = useState<'percent' | 'fixed'>('percent');

    if (!canOrganizer && !canShared) {
        return (
            <StatusNotice
                tone="warning"
                title="Todavía no puedes crear cupones"
            >
                <UnavailableReasons eventId={eventId} limits={limits} />
            </StatusNotice>
        );
    }

    const capBps =
        funding === 'organizer' ? limits.organizerFeeBps : limits.sharedCapBps;
    const minimum = formatCop(limits.minCharge);

    return (
        <Form
            {...EventCouponController.store.form(eventId)}
            options={{ preserveScroll: true }}
            resetOnSuccess
            className="grid gap-5 rounded-lg border bg-card p-4 sm:p-5"
        >
            {({ processing, errors }) => (
                <>
                    <h2 className="font-semibold">Nuevo cupón</h2>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="coupon-funding"
                            label="Quién pone el descuento"
                            error={errors.funding}
                            className="sm:col-span-2"
                        >
                            <Select
                                name="funding"
                                value={funding}
                                onValueChange={(value) =>
                                    setFunding(value as Funding)
                                }
                            >
                                <SelectTrigger
                                    id="coupon-funding"
                                    className="h-11 w-full sm:h-9"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        value="organizer"
                                        disabled={!canOrganizer}
                                    >
                                        {fundingLabels.organizer}
                                    </SelectItem>
                                    <SelectItem
                                        value="event_shared"
                                        disabled={!canShared}
                                    >
                                        {fundingLabels.event_shared}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <p className="text-sm text-muted-foreground">
                                {funding === 'organizer'
                                    ? `Lo pones tú, de tu comisión (hasta ${formatBps(limits.organizerFeeBps)}); en cada orden no pasa de lo que ganas en ella.`
                                    : `Lo pones con los fotógrafos, en proporción a lo que gana cada uno; hasta ${formatBps(limits.sharedCapBps)} (el menor que aceptaron).`}
                            </p>
                            {(!canOrganizer || !canShared) && (
                                <div className="text-sm text-muted-foreground">
                                    <UnavailableReasons
                                        eventId={eventId}
                                        limits={limits}
                                    />
                                </div>
                            )}
                        </Field>

                        <Field
                            id="coupon-code"
                            label="Código (opcional)"
                            hint="Sin código, generamos uno."
                            error={errors.code}
                        >
                            <Input
                                id="coupon-code"
                                name="code"
                                maxLength={40}
                                autoComplete="off"
                                autoCapitalize="characters"
                                spellCheck={false}
                                placeholder="CARRERA5"
                                aria-invalid={errors.code ? true : undefined}
                                className="h-11 font-mono uppercase sm:h-9"
                            />
                        </Field>

                        <Field
                            id="coupon-type"
                            label="Tipo"
                            error={errors.discount_type}
                        >
                            <Select
                                name="discount_type"
                                value={type}
                                onValueChange={(value) =>
                                    setType(value as 'percent' | 'fixed')
                                }
                            >
                                <SelectTrigger
                                    id="coupon-type"
                                    className="h-11 w-full sm:h-9"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="percent">
                                        Porcentaje del total
                                    </SelectItem>
                                    <SelectItem value="fixed">
                                        Monto fijo
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </Field>

                        {type === 'percent' ? (
                            <Field
                                id="coupon-percent"
                                label="Porcentaje"
                                hint={`Hasta ${formatBps(capBps)}. Si deja menos de ${minimum} por pagar, se pagan ${minimum}.`}
                                error={errors.percent}
                            >
                                <Input
                                    id="coupon-percent"
                                    name="percent"
                                    required
                                    inputMode="decimal"
                                    autoComplete="off"
                                    placeholder="5"
                                    aria-invalid={
                                        errors.percent ? true : undefined
                                    }
                                    className="h-11 font-mono tabular-nums sm:h-9"
                                />
                            </Field>
                        ) : (
                            <Field
                                id="coupon-amount"
                                label="Monto en pesos"
                                hint={`En cada orden no pasa del tope (${formatBps(capBps)} del total, y nunca más de lo que ganan quienes lo ponen). Si deja menos de ${minimum} por pagar, se pagan ${minimum}.`}
                                error={errors.amount}
                            >
                                <Input
                                    id="coupon-amount"
                                    name="amount"
                                    type="number"
                                    required
                                    min={1}
                                    step={1}
                                    inputMode="numeric"
                                    placeholder="5000"
                                    aria-invalid={
                                        errors.amount ? true : undefined
                                    }
                                    className="h-11 font-mono tabular-nums sm:h-9"
                                />
                            </Field>
                        )}

                        <Field
                            id="coupon-starts"
                            label="Desde (opcional)"
                            hint="Hora de Colombia. Vacío: desde ya."
                            error={errors.starts_at}
                        >
                            <Input
                                id="coupon-starts"
                                name="starts_at"
                                type="datetime-local"
                                className="h-11 sm:h-9"
                            />
                        </Field>

                        <Field
                            id="coupon-ends"
                            label="Hasta (opcional)"
                            hint="Hora de Colombia. Vacío: no vence."
                            error={errors.ends_at}
                        >
                            <Input
                                id="coupon-ends"
                                name="ends_at"
                                type="datetime-local"
                                className="h-11 sm:h-9"
                            />
                        </Field>

                        <Field
                            id="coupon-max-uses"
                            label="Usos totales (opcional)"
                            hint="Cuántos se regalan. Vacío: sin límite."
                            error={errors.max_uses}
                        >
                            <Input
                                id="coupon-max-uses"
                                name="max_uses"
                                type="number"
                                min={1}
                                step={1}
                                inputMode="numeric"
                                className="h-11 font-mono tabular-nums sm:h-9"
                            />
                        </Field>

                        <Field
                            id="coupon-per-buyer"
                            label="Usos por cuenta"
                            error={errors.max_uses_per_buyer}
                        >
                            <Input
                                id="coupon-per-buyer"
                                name="max_uses_per_buyer"
                                type="number"
                                required
                                min={1}
                                step={1}
                                defaultValue={1}
                                inputMode="numeric"
                                className="h-11 font-mono tabular-nums sm:h-9"
                            />
                        </Field>

                        <Field
                            id="coupon-email"
                            label="Correo (opcional)"
                            hint="Código personal: solo sirve si la compra es de ese correo. Tú se lo compartes."
                            error={errors.email}
                        >
                            <Input
                                id="coupon-email"
                                name="email"
                                type="email"
                                maxLength={255}
                                autoComplete="off"
                                inputMode="email"
                                className="h-11 sm:h-9"
                            />
                        </Field>

                        <Field
                            id="coupon-campaign"
                            label="Campaña (opcional)"
                            hint="Para ver cuánto costó cada una."
                            error={errors.campaign}
                        >
                            <Input
                                id="coupon-campaign"
                                name="campaign"
                                maxLength={80}
                                autoComplete="off"
                                placeholder="Patrocinador X"
                                className="h-11 sm:h-9"
                            />
                        </Field>
                    </div>

                    <Button
                        disabled={processing}
                        className="h-11 justify-self-start sm:h-9"
                    >
                        Crear cupón
                    </Button>
                </>
            )}
        </Form>
    );
}

/** Por qué no está disponible el cupón del organizador o el compartido. */
function UnavailableReasons({
    eventId,
    limits,
}: {
    eventId: number;
    limits: Limits;
}) {
    const reasons: { key: string; text: ReactNode }[] = [];

    if (limits.organizerFeeBps === 0) {
        reasons.push({
            key: 'organizer',
            text: 'Tu cupón sale de tu comisión, y en este evento es del 0 %.',
        });
    }

    if (limits.sharedCapBps === 0) {
        reasons.push({
            key: 'shared',
            text:
                limits.maxSharedBps === null ? (
                    <>
                        Para el compartido del evento, primero fija el descuento
                        compartido máximo en las{' '}
                        <Link
                            href={editRules(eventId)}
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            reglas del evento
                        </Link>
                        .
                    </>
                ) : (
                    `El compartido del evento espera a los fotógrafos: ${plural(limits.pendingPhotographers, 'fotógrafo con fotos todavía no acepta', 'fotógrafos con fotos todavía no aceptan')} el máximo actual (${formatBps(limits.maxSharedBps)}).`
                ),
        });
    }

    return (
        <ul className="grid gap-1">
            {reasons.map((reason) => (
                <li key={reason.key}>{reason.text}</li>
            ))}
        </ul>
    );
}

function Field({
    id,
    label,
    hint,
    error,
    className,
    children,
}: {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('grid content-start gap-2', className)}>
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-sm text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

EventCoupons.layout = (props: EventCouponsProps) => ({
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        { title: props.event.name, href: edit(props.event.id) },
        { title: 'Cupones', href: couponsIndex(props.event.id) },
    ],
});
