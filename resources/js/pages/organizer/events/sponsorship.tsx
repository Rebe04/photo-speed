import { Head, router, usePoll } from '@inertiajs/react';
import {
    CircleCheck,
    CircleSlash,
    Clock,
    CreditCard,
    HeartHandshake,
    Landmark,
    Upload,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ChangeEvent, ReactNode } from 'react';
import EventSponsorshipController from '@/actions/App/Http/Controllers/Organizer/EventSponsorshipController';
import { EmptyState } from '@/components/empty-state';
import { EventStatusBadge } from '@/components/event-status-badge';
import { EventTabs } from '@/components/event-tabs';
import InputError from '@/components/input-error';
import { SponsoredBadge } from '@/components/sponsored-badge';
import { StatusNotice } from '@/components/status-notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { postJson, putFile, validationMessage } from '@/lib/direct-upload';
import type { UploadTarget } from '@/lib/direct-upload';
import {
    formatBps,
    formatCop,
    formatDateTime,
    formatMegabytes,
    formatThousands,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import { edit, index } from '@/routes/organizer/events';
import { index as sponsorshipIndex } from '@/routes/organizer/events/sponsorship';
import type { EventStatus } from '@/types/events';

type Price = {
    photos: number;
    discountBps: number;
    /** Lo que se paga, con la pasarela incluida. */
    amount: number;
    /** El descuento se cortó en el mínimo de la plataforma. */
    floored: boolean;
    /** La firma del precio que vio. */
    quote: string;
};

type PackageStatus =
    | 'awaiting_payment'
    | 'in_review'
    | 'approved'
    | 'rejected'
    | 'expired';

type SponsorPackage = {
    id: number;
    photos: number;
    amount: number;
    discountBps: number;
    status: PackageStatus;
    statusLabel: string;
    method: string;
    rejectionReason: string | null;
    createdAt: string | null;
    canPay: boolean;
    paymentInProgress: boolean;
};

type SponsorshipProps = {
    event: {
        id: number;
        name: string;
        status: EventStatus;
        usesBibs: boolean;
        sponsored: boolean;
    };
    quota: { total: number; used: number };
    canBuy: boolean;
    cannotBuyReason: string | null;
    pricing: {
        photoPrice: number;
        minPhotos: number;
        tiers: Price[];
        acceptsTransfers: boolean;
        transferInstructions: string | null;
    };
    /** El precio de «Arma tu cupo», si escribió cuántas fotos. */
    quote: Price | null;
    quoteError: string | null;
    packages: SponsorPackage[];
    errors: Record<string, string>;
};

type Method = 'online' | 'transfer';

const RECEIPT_TYPES = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'application/pdf',
];
const RECEIPT_MAX_BYTES = 10 * 1024 * 1024;

/**
 * La pestaña «Patrocinio» del evento (EventSponsorshipController, §3.6,
 * tarea 1.28b): el organizador compra los paquetes de fotos de su evento
 * patrocinado, en línea o con el comprobante de una transferencia. En
 * borrador, el primer paquete aprobado activa el modo; después, cada
 * paquete agranda el cupo.
 */
export default function EventSponsorship(props: SponsorshipProps) {
    const { event, quota, canBuy, cannotBuyReason, packages } = props;
    const inProgress = packages.some((item) => item.paymentInProgress);

    // Mientras el banco aprueba un pago, se consulta solo lo que cambia.
    const { start, stop } = usePoll(
        5000,
        { only: ['event', 'quota', 'packages'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (inProgress) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [inProgress, start, stop]);

    return (
        <>
            <Head title={`Patrocinio · ${event.name}`} />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-3">
                    <div className="flex flex-wrap gap-2">
                        <EventStatusBadge status={event.status} />
                        {event.sponsored && <SponsoredBadge />}
                    </div>
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {event.name}
                    </h1>
                </header>

                <EventTabs
                    eventId={event.id}
                    current="sponsorship"
                    status={event.status}
                    usesBibs={event.usesBibs}
                    sponsored={event.sponsored}
                />

                <Intro event={event} />

                {event.sponsored && <QuotaCard quota={quota} />}

                {canBuy ? (
                    <BuyPackage {...props} />
                ) : (
                    cannotBuyReason && (
                        <StatusNotice
                            tone="warning"
                            title="No puedes comprar paquetes en este evento"
                        >
                            {cannotBuyReason}
                        </StatusNotice>
                    )
                )}

                <section className="grid gap-3">
                    <h2 className="font-semibold">Tus paquetes</h2>
                    {packages.length === 0 ? (
                        <EmptyState
                            icon={HeartHandshake}
                            title="Todavía no hay paquetes"
                            description="Cuando compres uno, aquí vas a ver su estado."
                        />
                    ) : (
                        <ul className="divide-y rounded-lg border bg-card">
                            {packages.map((item) => (
                                <PackageRow
                                    key={item.id}
                                    eventId={event.id}
                                    item={item}
                                />
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

function Intro({ event }: { event: SponsorshipProps['event'] }) {
    if (event.sponsored) {
        return (
            <p className="max-w-prose text-muted-foreground">
                Pagaste las fotos de tu evento: los competidores descargan las
                suyas gratis y los fotógrafos cobran contigo, por fuera de la
                plataforma. El evento recibe hasta las fotos que pagaste; si
                necesitas más, compra otro paquete y el cupo crece.
            </p>
        );
    }

    return (
        <div className="grid gap-2">
            <h2 className="font-display text-lg font-bold font-stretch-semi-expanded">
                Haz tu evento patrocinado
            </h2>
            <p className="max-w-prose text-muted-foreground">
                Paga por adelantado las fotos de tu evento y los competidores
                descargan las suyas gratis. Los fotógrafos cobran contigo, por
                fuera de la plataforma. Compra tu primer paquete: el evento
                queda patrocinado cuando lo aprobemos, y desde ahí se publica
                así.
            </p>
        </div>
    );
}

function QuotaCard({ quota }: { quota: SponsorshipProps['quota'] }) {
    const left = Math.max(0, quota.total - quota.used);
    const percent =
        quota.total === 0 ? 0 : Math.min(100, (quota.used / quota.total) * 100);

    return (
        <section className="grid gap-3 rounded-lg border bg-card p-4 sm:p-5">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p className="text-sm">
                    <span className="text-figure font-medium">
                        {formatThousands(quota.used)}
                    </span>{' '}
                    de{' '}
                    <span className="text-figure">
                        {formatThousands(quota.total)}
                    </span>{' '}
                    fotos usadas
                </p>
                <p className="text-sm text-muted-foreground">
                    Quedan {formatThousands(left)}
                </p>
            </div>
            <div
                role="progressbar"
                aria-label="Fotos usadas del cupo"
                aria-valuemin={0}
                aria-valuemax={quota.total}
                aria-valuenow={quota.used}
                className="h-2 overflow-hidden rounded-full bg-muted"
            >
                <div
                    className="h-full rounded-full bg-primary"
                    style={{ width: `${percent}%` }}
                />
            </div>
            {quota.total === 0 && (
                <p className="text-sm text-muted-foreground">
                    Mientras no haya un paquete aprobado, los fotógrafos no
                    pueden subir fotos.
                </p>
            )}
        </section>
    );
}

/**
 * Elegir el paquete, ver el precio y pagarlo. «Arma tu cupo» le pregunta el
 * precio al servidor: es el mismo que se cobra.
 */
function BuyPackage({
    event,
    pricing,
    quote,
    quoteError,
    errors,
}: SponsorshipProps) {
    const [choice, setChoice] = useState<number | 'custom' | null>(
        pricing.tiers[0]?.photos ?? 'custom',
    );
    const [custom, setCustom] = useState(quote ? String(quote.photos) : '');
    const [method, setMethod] = useState<Method>('online');
    const [terms, setTerms] = useState(false);
    const [receipt, setReceipt] = useState<File | null>(null);
    const [receiptError, setReceiptError] = useState<string | null>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [processing, setProcessing] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);

    // Pregunta el precio de «Arma tu cupo» un momento después de escribir.
    useEffect(() => {
        if (choice !== 'custom') {
            return;
        }

        const photos = Number.parseInt(custom, 10);

        if (
            !Number.isFinite(photos) ||
            photos <= 0 ||
            quote?.photos === photos
        ) {
            return;
        }

        const timer = window.setTimeout(() => {
            router.reload({
                data: { fotos: photos },
                only: ['quote', 'quoteError'],
            });
        }, 400);

        return () => window.clearTimeout(timer);
    }, [choice, custom, quote?.photos]);

    const customPhotos = Number.parseInt(custom, 10);
    const selected: Price | null =
        choice === 'custom'
            ? quote !== null && quote.photos === customPhotos
                ? quote
                : null
            : (pricing.tiers.find((tier) => tier.photos === choice) ?? null);

    function onReceipt(changeEvent: ChangeEvent<HTMLInputElement>) {
        const file = changeEvent.target.files?.[0] ?? null;
        setReceiptError(null);

        if (file && !RECEIPT_TYPES.includes(file.type)) {
            setReceiptError('El comprobante debe ser una imagen o un PDF.');
            setReceipt(null);

            return;
        }

        if (file && file.size > RECEIPT_MAX_BYTES) {
            setReceiptError(
                `El comprobante puede pesar hasta ${formatMegabytes(RECEIPT_MAX_BYTES)}.`,
            );
            setReceipt(null);

            return;
        }

        setReceipt(file);
    }

    async function submit() {
        if (selected === null) {
            return;
        }

        const data: Record<string, string | number> = {
            photos: selected.photos,
            quote: selected.quote,
            method,
            terms: terms ? 1 : 0,
        };

        setProcessing(true);

        if (method === 'transfer') {
            if (receipt === null) {
                setReceiptError('Sube el comprobante de la transferencia.');
                setProcessing(false);

                return;
            }

            try {
                const target = await postJson<UploadTarget>(
                    EventSponsorshipController.receiptUrl.url(event.id),
                    { content_type: receipt.type, size: receipt.size },
                );
                setProgress(0);
                await putFile(target, receipt, setProgress);
                data.receipt_path = target.path;
            } catch (exception) {
                setProgress(null);
                setProcessing(false);
                setReceiptError(
                    validationMessage(exception) ??
                        'No pudimos subir el comprobante. Revisa tu conexión e inténtalo de nuevo.',
                );

                return;
            }
        }

        router.post(EventSponsorshipController.store.url(event.id), data, {
            preserveScroll: true,
            onSuccess: () => {
                setReceipt(null);
                setTerms(false);

                if (fileInput.current) {
                    fileInput.current.value = '';
                }
            },
            onFinish: () => {
                setProgress(null);
                setProcessing(false);
            },
        });
    }

    return (
        <section className="grid gap-5 rounded-lg border bg-card p-4 sm:p-5">
            <div className="grid gap-1">
                <h2 className="font-semibold">Comprar un paquete</h2>
                <p className="text-sm text-muted-foreground">
                    Cada foto confirmada de cualquier fotógrafo cuenta para el
                    cupo. El precio ya incluye la comisión del pago.
                </p>
            </div>

            <fieldset className="grid gap-3">
                <legend className="sr-only">Paquete</legend>
                <div className="grid gap-3 sm:grid-cols-2">
                    {pricing.tiers.map((tier) => (
                        <OptionCard
                            key={tier.photos}
                            selected={choice === tier.photos}
                            onSelect={() => setChoice(tier.photos)}
                            title={`${formatThousands(tier.photos)} fotos`}
                            badge={
                                tier.discountBps > 0
                                    ? `${formatBps(tier.discountBps)} de descuento`
                                    : null
                            }
                        >
                            <p className="text-figure text-lg font-medium">
                                {formatCop(tier.amount)}
                            </p>
                            <p className="text-exif text-muted-foreground">
                                {formatCop(
                                    Math.round(tier.amount / tier.photos),
                                )}{' '}
                                por foto
                            </p>
                        </OptionCard>
                    ))}

                    <OptionCard
                        selected={choice === 'custom'}
                        onSelect={() => setChoice('custom')}
                        title="Arma tu cupo"
                        badge={null}
                    >
                        <p className="text-exif text-muted-foreground">
                            Desde {formatThousands(pricing.minPhotos)} fotos, a{' '}
                            {formatCop(pricing.photoPrice)} cada una.
                        </p>
                    </OptionCard>
                </div>

                {choice === 'custom' && (
                    <div className="grid gap-2 sm:max-w-xs">
                        <Label htmlFor="sponsor-photos">¿Cuántas fotos?</Label>
                        <Input
                            id="sponsor-photos"
                            type="number"
                            min={pricing.minPhotos}
                            step={1}
                            inputMode="numeric"
                            value={custom}
                            onChange={(changeEvent) =>
                                setCustom(changeEvent.target.value)
                            }
                            placeholder={String(pricing.minPhotos)}
                            aria-invalid={quoteError ? true : undefined}
                            className="h-11 font-mono tabular-nums sm:h-9"
                        />
                        <InputError message={quoteError ?? undefined} />
                    </div>
                )}
                <InputError message={errors.photos} />
            </fieldset>

            {selected && (
                <div className="grid gap-1 rounded-md bg-muted/50 p-3 text-sm">
                    <p>
                        <span className="font-medium">
                            {formatThousands(selected.photos)} fotos
                        </span>{' '}
                        por{' '}
                        <span className="text-figure font-medium">
                            {formatCop(selected.amount)}
                        </span>
                    </p>
                    {selected.floored && (
                        <p className="text-muted-foreground">
                            El descuento llega hasta el precio mínimo por foto.
                        </p>
                    )}
                </div>
            )}

            {pricing.acceptsTransfers && (
                <fieldset className="grid gap-3">
                    <legend className="mb-2 text-sm font-medium">
                        ¿Cómo pagas?
                    </legend>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <OptionCard
                            selected={method === 'online'}
                            onSelect={() => setMethod('online')}
                            title="En línea"
                            icon={<CreditCard aria-hidden className="size-4" />}
                            badge={null}
                        >
                            <p className="text-exif text-muted-foreground">
                                Tarjeta, PSE o Nequi. El paquete queda listo al
                                aprobarse el pago.
                            </p>
                        </OptionCard>
                        <OptionCard
                            selected={method === 'transfer'}
                            onSelect={() => setMethod('transfer')}
                            title="Por transferencia"
                            icon={<Landmark aria-hidden className="size-4" />}
                            badge={null}
                        >
                            <p className="text-exif text-muted-foreground">
                                Subes el comprobante y lo revisamos.
                            </p>
                        </OptionCard>
                    </div>
                    <InputError message={errors.method} />

                    {method === 'transfer' && (
                        <div className="grid gap-3">
                            {pricing.transferInstructions && (
                                <div className="rounded-md border p-3 text-sm whitespace-pre-wrap">
                                    {pricing.transferInstructions}
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="sponsor-receipt">
                                    Comprobante (imagen o PDF)
                                </Label>
                                <input
                                    ref={fileInput}
                                    id="sponsor-receipt"
                                    type="file"
                                    accept={RECEIPT_TYPES.join(',')}
                                    onChange={onReceipt}
                                    className="text-sm file:mr-3 file:rounded-md file:border file:bg-background file:px-3 file:py-2 file:text-sm"
                                />
                                {progress !== null && (
                                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <Upload
                                            aria-hidden
                                            className="size-4"
                                        />
                                        Subiendo el comprobante… {progress}%
                                    </p>
                                )}
                                <InputError
                                    message={
                                        receiptError ??
                                        errors.receipt ??
                                        errors.receipt_path
                                    }
                                />
                            </div>
                        </div>
                    )}
                </fieldset>
            )}

            <div className="grid gap-2">
                <div className="flex items-start gap-3">
                    <Checkbox
                        id="sponsor-terms"
                        checked={terms}
                        onCheckedChange={(checked) =>
                            setTerms(checked === true)
                        }
                        className="mt-0.5"
                    />
                    <Label
                        htmlFor="sponsor-terms"
                        className="leading-snug font-normal"
                    >
                        Entiendo que las fotos que no se usen no se devuelven.
                    </Label>
                </div>
                <InputError message={errors.terms} />
            </div>

            <InputError message={errors.payment} />

            <Button
                type="button"
                onClick={() => void submit()}
                disabled={processing || selected === null || !terms}
                className="h-12 w-full sm:h-9 sm:w-auto sm:justify-self-start"
            >
                {method === 'online'
                    ? selected
                        ? `Pagar ${formatCop(selected.amount)} en línea`
                        : 'Pagar en línea'
                    : 'Enviar comprobante'}
            </Button>
        </section>
    );
}

function OptionCard({
    selected,
    onSelect,
    title,
    badge,
    icon,
    children,
}: {
    selected: boolean;
    onSelect: () => void;
    title: string;
    badge: string | null;
    icon?: ReactNode;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={selected}
            onClick={onSelect}
            className={cn(
                'grid content-start gap-1.5 rounded-lg border p-4 text-left transition-colors duration-(--motion-instant)',
                selected
                    ? 'border-foreground bg-accent'
                    : 'hover:border-foreground/40',
            )}
        >
            <span className="flex flex-wrap items-center gap-2 font-medium">
                {icon}
                {title}
                {badge && <Badge variant="secondary">{badge}</Badge>}
            </span>
            {children}
        </button>
    );
}

const statusIcons: Record<PackageStatus, typeof CircleCheck> = {
    awaiting_payment: Clock,
    in_review: Clock,
    approved: CircleCheck,
    rejected: CircleSlash,
    expired: CircleSlash,
};

function PackageRow({
    eventId,
    item,
}: {
    eventId: number;
    item: SponsorPackage;
}) {
    const Icon = statusIcons[item.status];

    return (
        <li className="grid gap-2 p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="grid gap-1">
                    <p className="font-medium">
                        {formatThousands(item.photos)} fotos
                        {item.discountBps > 0 &&
                            ` · ${formatBps(item.discountBps)} de descuento`}
                    </p>
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="outline" className="gap-1.5">
                            <Icon
                                aria-hidden
                                className={
                                    item.status === 'approved'
                                        ? 'text-success-foreground'
                                        : undefined
                                }
                            />
                            {item.paymentInProgress
                                ? 'Pago en proceso'
                                : item.statusLabel}
                        </Badge>
                        <span className="text-exif text-muted-foreground">
                            {item.method}
                            {item.createdAt &&
                                ` · ${formatDateTime(item.createdAt)}`}
                        </span>
                    </div>
                </div>
                <p className="text-figure font-medium">
                    {formatCop(item.amount)}
                </p>
            </div>

            {item.status === 'rejected' && item.rejectionReason && (
                <p className="text-sm text-muted-foreground">
                    No lo aprobamos: {item.rejectionReason}
                </p>
            )}

            {item.status === 'in_review' && (
                <p className="text-sm text-muted-foreground">
                    Estamos revisando tu comprobante. Te escribimos cuando lo
                    aprobemos.
                </p>
            )}

            {item.canPay && (
                <Button
                    type="button"
                    size="sm"
                    className="h-11 justify-self-start sm:h-8"
                    onClick={() =>
                        router.post(
                            EventSponsorshipController.pay.url({
                                event: eventId,
                                package: item.id,
                            }),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    Pagar
                </Button>
            )}
        </li>
    );
}

EventSponsorship.layout = (props: SponsorshipProps) => ({
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        { title: props.event.name, href: edit(props.event.id) },
        { title: 'Patrocinio', href: sponsorshipIndex(props.event.id) },
    ],
});
