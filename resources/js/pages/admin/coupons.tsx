import { Form, Head } from '@inertiajs/react';
import {
    CircleCheck,
    CircleSlash,
    Clock,
    Send,
    TicketPercent,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import CouponController from '@/actions/App/Http/Controllers/Admin/CouponController';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
    formatCop,
    formatDateTime,
    formatShortDate,
    todayInBogota,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/coupons';

/** Los del organizador (1.27b) también salen en la lista; aquí solo se crean los dos primeros. */
type Funding = 'platform' | 'shared' | 'organizer' | 'event_shared';

type Coupon = {
    id: number;
    code: string;
    funding: Funding;
    /** «5 %», «$10.000» o «Gratis». */
    value: string;
    event: { name: string; slug: string } | null;
    startsAt: string | null;
    endsAt: string | null;
    maxUses: number | null;
    maxUsesPerBuyer: number;
    /** Código personal: solo para la compra de ese correo. */
    email: string | null;
    campaign: string | null;
    /** El mensaje del correo, ya con el descuento en lugar del marcador. */
    message: string | null;
    /** El último envío por correo (ISO 8601). */
    sentAt: string | null;
    /** Órdenes pagadas con el código. */
    uses: number;
    /** Órdenes pendientes sin vencer, que apartan un uso. */
    reserved: number;
    /** El descuento que se dio en las órdenes pagadas. */
    cost: number;
    active: boolean;
    expired: boolean;
};

type Campaign = { name: string; coupons: number; uses: number; cost: number };

type CouponsProps = {
    coupons: Coupon[];
    campaigns: Campaign[];
    events: { id: number; name: string; date: string }[];
    /** Un cupón no deja por pagar menos que esto (Coupon::discountFor). */
    minCharge: number;
};

const fundingLabels: Record<Funding, string> = {
    platform: 'De la plataforma',
    shared: 'Compartido especial',
    organizer: 'Del organizador',
    event_shared: 'Compartido del evento',
};

/**
 * Admin → Cupones (CouponController, tarea 1.27), solo el superadmin: los
 * códigos de descuento sobre el total de la orden (§3.5), con sus usos y su
 * costo, el total por campaña y el formulario para crear uno. Un cupón no
 * se edita: se desactiva y se crea otro.
 */
export default function Coupons({
    coupons,
    campaigns,
    events,
    minCharge,
}: CouponsProps) {
    return (
        <>
            <Head title="Cupones" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <div className="grid gap-1.5">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Cupones
                    </h1>
                    <p className="max-w-prose text-muted-foreground">
                        Códigos que el comprador escribe al pagar y que bajan el
                        total de su orden. Un uso cuenta cuando la orden se
                        paga; mientras está pendiente, lo aparta. El costo es el
                        descuento que se dio en las órdenes pagadas.
                    </p>
                </div>

                <NewCoupon events={events} minCharge={minCharge} />

                {campaigns.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="font-semibold">Por campaña</h2>
                        <ul className="divide-y rounded-lg border bg-card">
                            {campaigns.map((campaign) => (
                                <li
                                    key={campaign.name}
                                    className="flex flex-wrap items-baseline justify-between gap-3 p-4"
                                >
                                    <div className="grid gap-0.5">
                                        <p className="font-medium">
                                            {campaign.name}
                                        </p>
                                        <p className="text-exif text-muted-foreground">
                                            {plural(
                                                campaign.coupons,
                                                'código',
                                                'códigos',
                                            )}{' '}
                                            ·{' '}
                                            {plural(
                                                campaign.uses,
                                                'uso',
                                                'usos',
                                            )}
                                        </p>
                                    </div>
                                    <p className="text-figure font-medium">
                                        {formatCop(campaign.cost)}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="grid gap-3">
                    <h2 className="font-semibold">Códigos</h2>
                    {coupons.length === 0 ? (
                        <EmptyState
                            icon={TicketPercent}
                            title="Todavía no hay cupones"
                            description="Crea el primero con el formulario de arriba."
                        />
                    ) : (
                        <ul className="divide-y rounded-lg border bg-card">
                            {coupons.map((coupon) => (
                                <CouponRow key={coupon.id} coupon={coupon} />
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

function CouponRow({ coupon }: { coupon: Coupon }) {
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
                    <p className="text-exif text-muted-foreground">costo</p>
                </div>
            </div>

            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                <dt className="text-muted-foreground">Evento</dt>
                <dd>{coupon.event?.name ?? 'Todos los eventos'}</dd>
                <dt className="text-muted-foreground">Usos</dt>
                <dd>
                    {uses}
                    {coupon.reserved > 0 &&
                        ` · ${plural(coupon.reserved, 'apartado', 'apartados')}`}{' '}
                    · {plural(coupon.maxUsesPerBuyer, 'uso', 'usos')} por cuenta
                </dd>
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
                        <dd className="break-all">
                            {coupon.email}
                            <span className="block text-muted-foreground">
                                {coupon.sentAt
                                    ? `Enviado el ${formatDateTime(coupon.sentAt)}`
                                    : 'Todavía no se le ha enviado'}
                            </span>
                        </dd>
                    </>
                )}
                {coupon.campaign && (
                    <>
                        <dt className="text-muted-foreground">Campaña</dt>
                        <dd>{coupon.campaign}</dd>
                    </>
                )}
            </dl>

            {coupon.message && (
                <blockquote className="border-l-2 border-border pl-3 text-sm whitespace-pre-line text-muted-foreground">
                    {coupon.message}
                </blockquote>
            )}

            <div className="flex flex-wrap gap-2">
                <Form
                    {...CouponController.update.form(coupon.id)}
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
                {coupon.email && coupon.active && !coupon.expired && (
                    <Form
                        {...CouponController.send.form(coupon.id)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                variant="outline"
                                size="sm"
                                className="h-11 sm:h-8"
                                disabled={processing}
                            >
                                <Send aria-hidden />
                                {coupon.sentAt ? 'Reenviar' : 'Enviar'}
                            </Button>
                        )}
                    </Form>
                )}
            </div>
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
 * Crear un cupón. Sin código, el servidor genera uno. El 100 % solo existe
 * en los de la plataforma; el compartido llega hasta el 99 %.
 */
function NewCoupon({
    events,
    minCharge,
}: {
    events: CouponsProps['events'];
    minCharge: number;
}) {
    const [funding, setFunding] = useState<Funding>('platform');
    const [type, setType] = useState<'percent' | 'fixed'>('percent');
    const [eventId, setEventId] = useState('all');
    const [percent, setPercent] = useState('');
    const [amount, setAmount] = useState('');
    const [endsAt, setEndsAt] = useState('');
    // Se cambió «Hasta» a mano: no se vuelve a llenar solo.
    const [endsTouched, setEndsTouched] = useState(false);
    const [email, setEmail] = useState('');
    const [message, setMessage] = useState('');
    const [send, setSend] = useState(true);

    const reset = () => {
        setEventId('all');
        setPercent('');
        setAmount('');
        setEndsAt('');
        setEndsTouched(false);
        setEmail('');
        setMessage('');
        setSend(true);
    };

    return (
        <Form
            {...CouponController.store.form()}
            options={{ preserveScroll: true }}
            resetOnSuccess
            onSuccess={reset}
            className="grid gap-5 rounded-lg border bg-card p-4 sm:p-5"
        >
            {({ processing, errors }) => (
                <>
                    <h2 className="font-semibold">Nuevo cupón</h2>

                    <div className="grid gap-4 sm:grid-cols-2">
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
                                placeholder="VERANO5"
                                aria-invalid={errors.code ? true : undefined}
                                className="h-11 font-mono uppercase sm:h-9"
                            />
                        </Field>

                        <Field
                            id="coupon-funding"
                            label="Quién pone el descuento"
                            hint={
                                funding === 'platform'
                                    ? 'Fotógrafos y organizador cobran como a precio completo.'
                                    : 'Todos ponen en proporción a lo que ganan. Hasta el 99 %.'
                            }
                            error={errors.funding}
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
                                    <SelectItem value="platform">
                                        {fundingLabels.platform}
                                    </SelectItem>
                                    <SelectItem value="shared">
                                        {fundingLabels.shared}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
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
                                hint={minChargeHint(funding, minCharge)}
                                error={errors.percent}
                            >
                                <Input
                                    id="coupon-percent"
                                    name="percent"
                                    value={percent}
                                    onChange={(event) =>
                                        setPercent(event.target.value)
                                    }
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
                                hint={minChargeHint(funding, minCharge)}
                                error={errors.amount}
                            >
                                <Input
                                    id="coupon-amount"
                                    name="amount"
                                    type="number"
                                    value={amount}
                                    onChange={(event) =>
                                        setAmount(event.target.value)
                                    }
                                    required
                                    min={1}
                                    step={1}
                                    inputMode="numeric"
                                    placeholder="10000"
                                    aria-invalid={
                                        errors.amount ? true : undefined
                                    }
                                    className="h-11 font-mono tabular-nums sm:h-9"
                                />
                            </Field>
                        )}

                        <Field
                            id="coupon-event"
                            label="Evento"
                            error={errors.event_id}
                            className="sm:col-span-2"
                        >
                            <input
                                type="hidden"
                                name="event_id"
                                value={eventId === 'all' ? '' : eventId}
                            />
                            <Select value={eventId} onValueChange={setEventId}>
                                <SelectTrigger
                                    id="coupon-event"
                                    className="h-11 w-full sm:h-9"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los eventos
                                    </SelectItem>
                                    {events.map((event) => (
                                        <SelectItem
                                            key={event.id}
                                            value={String(event.id)}
                                        >
                                            {event.name} ·{' '}
                                            {formatShortDate(event.date)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>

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
                            hint={
                                email
                                    ? 'Con correo, vence a los 60 días; puedes cambiarlo.'
                                    : 'Vacío: no vence.'
                            }
                            error={errors.ends_at}
                        >
                            <Input
                                id="coupon-ends"
                                name="ends_at"
                                type="datetime-local"
                                value={endsAt}
                                onChange={(event) => {
                                    setEndsAt(event.target.value);
                                    setEndsTouched(true);
                                }}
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
                            hint="Código personal: solo sirve si la compra es de ese correo."
                            error={errors.email}
                        >
                            <Input
                                id="coupon-email"
                                name="email"
                                type="email"
                                value={email}
                                onChange={(event) => {
                                    const value = event.target.value;
                                    setEmail(value);

                                    // El código personal vence a los 60
                                    // días, salvo que se haya elegido otra
                                    // fecha o se haya borrado a mano.
                                    if (
                                        value.includes('@') &&
                                        !endsAt &&
                                        !endsTouched
                                    ) {
                                        setEndsAt(inSixtyDays());
                                    }
                                }}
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

                    {email.trim() !== '' && (
                        <CouponMessage
                            message={message}
                            onMessageChange={setMessage}
                            discount={discountPreview(type, percent, amount)}
                            send={send}
                            onSendChange={setSend}
                            error={errors.message}
                        />
                    )}

                    <Button
                        disabled={processing}
                        className="h-11 justify-self-start sm:h-9"
                    >
                        {email.trim() !== '' && send
                            ? 'Crear y enviar cupón'
                            : 'Crear cupón'}
                    </Button>
                </>
            )}
        </Form>
    );
}

/** En el mensaje, el servidor lo cambia por el descuento (Coupon::DISCOUNT_MARKER). */
const DISCOUNT_MARKER = '{descuento}';

const MAX_MESSAGE = 1000;

/** Plantillas fijas: se cargan en el texto y se pueden editar. */
const messageTemplates: { key: string; label: string; text: string }[] = [
    {
        key: 'apology',
        label: 'Disculpas',
        text: `Supimos que tuviste inconvenientes con tu compra. En PhotoSpeed queremos disculparnos por las molestias; por eso te regalamos ${DISCOUNT_MARKER} de descuento sobre el total de tu próxima compra.`,
    },
    {
        key: 'gift',
        label: 'Regalo',
        text: `Gracias por ser parte de nuestros eventos. En PhotoSpeed queremos darte un regalo: ${DISCOUNT_MARKER} de descuento sobre el total de tu próxima compra.`,
    },
    { key: 'empty', label: 'Vacío', text: '' },
];

/**
 * El mensaje del correo del código personal (CouponGift): una plantilla
 * que se carga y se edita, o un texto propio, o nada. «Insertar descuento»
 * pone el marcador donde está el cursor; el servidor lo cambia por el
 * descuento real al enviar. Las instrucciones de uso las agrega el correo
 * con las reglas del cupón.
 */
function CouponMessage({
    message,
    onMessageChange,
    discount,
    send,
    onSendChange,
    error,
}: {
    message: string;
    onMessageChange: (message: string) => void;
    /** El descuento del formulario, para la vista previa. */
    discount: string;
    send: boolean;
    onSendChange: (send: boolean) => void;
    error?: string;
}) {
    const textarea = useRef<HTMLTextAreaElement>(null);
    // Una plantilla que reemplazaría lo que ya se escribió, por confirmar.
    const [pending, setPending] = useState<string | null>(null);

    const choose = (text: string) => {
        if (message.trim() === '' || message === text) {
            onMessageChange(text);
            setPending(null);
        } else {
            setPending(text);
        }
    };

    const insertMarker = () => {
        const field = textarea.current;
        const start = field?.selectionStart ?? message.length;
        const end = field?.selectionEnd ?? message.length;
        const next =
            message.slice(0, start) + DISCOUNT_MARKER + message.slice(end);

        if (next.length > MAX_MESSAGE) {
            return;
        }

        onMessageChange(next);

        // El cursor queda después del marcador.
        requestAnimationFrame(() => {
            const cursor = start + DISCOUNT_MARKER.length;
            field?.focus();
            field?.setSelectionRange(cursor, cursor);
        });
    };

    const preview = message.trim().replaceAll(DISCOUNT_MARKER, discount);

    return (
        <section className="grid gap-3 rounded-md border border-dashed p-4">
            <div className="grid gap-1">
                <h3 className="font-medium">Correo para el cliente</h3>
                <p className="text-sm text-muted-foreground">
                    El mensaje va arriba; debajo, el correo agrega el código y
                    cómo usarlo con las reglas del cupón. Sin mensaje, llega
                    solo el cupón.
                </p>
            </div>

            <div className="flex flex-wrap gap-2">
                {messageTemplates.map((template) => (
                    <Button
                        key={template.key}
                        type="button"
                        variant="secondary"
                        size="sm"
                        className="h-11 sm:h-8"
                        onClick={() => choose(template.text)}
                    >
                        {template.label}
                    </Button>
                ))}
            </div>

            {pending !== null && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center gap-2 rounded-md bg-muted p-3 text-sm"
                >
                    <span className="flex-1">
                        Esto reemplaza lo que escribiste.
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        className="h-11 sm:h-8"
                        onClick={() => {
                            onMessageChange(pending);
                            setPending(null);
                        }}
                    >
                        Reemplazar
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-11 sm:h-8"
                        onClick={() => setPending(null)}
                    >
                        Cancelar
                    </Button>
                </div>
            )}

            <div className="grid gap-2">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <Label htmlFor="coupon-message">Mensaje (opcional)</Label>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="h-11 sm:h-8"
                        onClick={insertMarker}
                    >
                        <TicketPercent aria-hidden />
                        Insertar descuento
                    </Button>
                </div>
                <Textarea
                    ref={textarea}
                    id="coupon-message"
                    name="message"
                    value={message}
                    onChange={(event) => onMessageChange(event.target.value)}
                    maxLength={MAX_MESSAGE}
                    rows={4}
                    aria-invalid={error ? true : undefined}
                    aria-describedby="coupon-message-hint"
                />
                <p
                    id="coupon-message-hint"
                    className="text-sm text-muted-foreground"
                >
                    <span className="font-mono">{DISCOUNT_MARKER}</span> se
                    cambia por el descuento del cupón. {message.length}/
                    {MAX_MESSAGE}
                </p>
                <InputError message={error} />
            </div>

            {preview && (
                <div className="grid gap-1">
                    <p className="text-exif text-muted-foreground">
                        Así se lee
                    </p>
                    <p className="text-sm whitespace-pre-line">{preview}</p>
                </div>
            )}

            <label className="flex min-h-11 items-center gap-3 text-sm">
                <Checkbox
                    name="send"
                    value="1"
                    checked={send}
                    onCheckedChange={(checked) =>
                        onSendChange(checked === true)
                    }
                />
                Enviarlo por correo al crearlo
            </label>
        </section>
    );
}

/** Lo que va en lugar del marcador en la vista previa: «10 %» o «$10.000». */
function discountPreview(
    type: 'percent' | 'fixed',
    percent: string,
    amount: string,
): string {
    if (type === 'fixed') {
        const value = Number(amount);

        return value > 0 ? formatCop(value) : '$…';
    }

    const value = percent.trim().replace('.', ',');

    return `${value || '…'} %`;
}

/**
 * Lo que pasa si el descuento deja casi nada por pagar: nunca queda entre
 * $1 y el mínimo (Coupon::discountFor).
 */
function minChargeHint(funding: Funding, minCharge: number): string {
    const minimum = formatCop(minCharge);

    return funding === 'platform'
        ? `100 % es gratis, sin pasarela. Si deja menos de ${minimum} por pagar, la orden también queda gratis.`
        : `Si deja menos de ${minimum} por pagar, se pagan ${minimum}.`;
}

/** Dentro de 60 días, hasta el final del día, para un datetime-local. */
function inSixtyDays(): string {
    const [year, month, day] = todayInBogota().split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day + 60));

    return `${date.toISOString().slice(0, 10)}T23:59`;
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

Coupons.layout = {
    breadcrumbs: [{ title: 'Cupones', href: index() }],
};
