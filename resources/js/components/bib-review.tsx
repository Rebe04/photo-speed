import { Form, Link, usePage } from '@inertiajs/react';
import {
    Check,
    CircleHelp,
    EyeOff,
    Images,
    Maximize2,
    Pencil,
    RotateCcw,
    X,
} from 'lucide-react';
import type { ComponentType, ReactNode } from 'react';
import { useRef, useState } from 'react';
import { BibPhotoZoom } from '@/components/bib-photo-zoom';
import { FrameCorners } from '@/components/brand/frame-corners';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatBib, isShortReading } from '@/lib/bib';
import { formatBps, formatCameraTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type organizerBibs from '@/routes/organizer/events/bibs';
import type {
    BibPhotoView,
    BibReviewFilter,
    BibReviewPhoto,
    BibReviewProps,
    BoxedBib,
    PhotoBib,
} from '@/types/bibs';

/**
 * Rutas de la identificación: las del organizador
 * (`@/routes/organizer/events/bibs`) o las del admin
 * (`@/routes/admin/events/bibs`), que tienen la misma forma.
 */
export type BibRoutes = typeof organizerBibs;

const filters: {
    key: BibReviewFilter;
    label: string;
    hint: string;
    empty: { title: string; description: string };
}[] = [
    {
        key: 'sold-bibs',
        label: 'De dorsales vendidos',
        hint: 'Sugerencias de dorsales que alguien ya compró en paquete. Al confirmarlas, la foto le llega a ese comprador.',
        empty: {
            title: 'No hay sugerencias de dorsales vendidos',
            description:
                'Cuando alguien compre el paquete de un dorsal, sus fotos por confirmar aparecen aquí primero.',
        },
    },
    {
        key: 'suggested',
        label: 'Con sugerencia',
        hint: 'El OCR leyó un número, pero con dudas. Confírmalo, corrígelo o descártalo.',
        empty: {
            title: 'No quedan sugerencias por revisar',
            description:
                'Revisa las fotos sin sugerencia: puede que el OCR no haya leído su dorsal.',
        },
    },
    {
        key: 'unsuggested',
        label: 'Sin sugerencia',
        hint: 'El OCR no leyó ningún dorsal. Escribe el número si se ve, o márcala sin dorsal visible.',
        empty: {
            title: 'No quedan fotos por identificar',
            description:
                'Todas las fotos listas tienen dorsal o están marcadas sin dorsal visible.',
        },
    },
    {
        key: 'without-bib',
        label: 'Sin dorsal visible',
        hint: 'Ya las revisaron y no se ve ningún dorsal. Se siguen vendiendo en el apartado de fotos sin identificar.',
        empty: {
            title: 'Ninguna foto marcada sin dorsal visible',
            description:
                'Cuando una foto no muestre ningún dorsal (público, paisaje, de espalda), márcala así para que salga de las pendientes.',
        },
    },
    {
        key: 'all',
        label: 'Todas',
        hint: 'Todas las fotos listas, también las identificadas, por si hay que corregir un dorsal.',
        empty: {
            title: 'Todavía no hay fotos listas',
            description:
                'Cuando los fotógrafos suban fotos y terminemos de leer sus dorsales, aparecen aquí.',
        },
    },
];

/**
 * Identificación de dorsales de un evento (tarea 1.11): los apartados con
 * sus cifras, las fotos del apartado y la paginación. La usan el organizador
 * y el admin; cada uno pasa sus rutas.
 */
export function BibReview({
    review,
    routes,
}: {
    review: BibReviewProps;
    routes: BibRoutes;
}) {
    const { event, filter, counts, photos, pagination } = review;
    const current = filters.find((item) => item.key === filter) ?? filters[0];

    return (
        <div className="grid gap-6">
            <div className="grid gap-3">
                <nav aria-label="Apartados de fotos">
                    <ul className="flex flex-wrap gap-2">
                        {filters.map((item) => {
                            const active = item.key === filter;

                            return (
                                <li key={item.key}>
                                    <Link
                                        href={routes.index(event.id, {
                                            query: { filter: item.key },
                                        })}
                                        preserveScroll
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-medium transition-colors duration-(--motion-instant) sm:min-h-9',
                                            active
                                                ? 'border-foreground bg-foreground text-background'
                                                : 'bg-card text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {item.label}
                                        <span className="text-figure text-xs">
                                            {counts[item.key]}
                                        </span>
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>
                <p className="max-w-prose text-sm text-muted-foreground">
                    {current.hint}
                </p>
            </div>

            {photos.length === 0 ? (
                <EmptyState
                    icon={Images}
                    title={current.empty.title}
                    description={current.empty.description}
                />
            ) : (
                <>
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {photos.map((photo) => (
                            <PhotoBibCard
                                key={photo.id}
                                eventId={event.id}
                                photo={photo}
                                routes={routes}
                                bibRange={
                                    event.bibMin !== null &&
                                    event.bibMax !== null
                                        ? [event.bibMin, event.bibMax]
                                        : null
                                }
                                bibDigits={event.bibDigits}
                            />
                        ))}
                    </ul>

                    {pagination.lastPage > 1 && (
                        <nav
                            aria-label="Páginas"
                            className="flex flex-wrap items-center justify-between gap-3"
                        >
                            <p className="text-sm text-muted-foreground">
                                Fotos{' '}
                                <span className="text-figure">
                                    {pagination.from}–{pagination.to}
                                </span>{' '}
                                de{' '}
                                <span className="text-figure">
                                    {pagination.total}
                                </span>
                            </p>
                            <div className="flex gap-2">
                                <PageLink href={pagination.prevUrl}>
                                    Anterior
                                </PageLink>
                                <PageLink href={pagination.nextUrl}>
                                    Siguiente
                                </PageLink>
                            </div>
                        </nav>
                    )}
                </>
            )}
        </div>
    );
}

function PageLink({
    href,
    children,
}: {
    href: string | null;
    children: ReactNode;
}) {
    if (href === null) {
        return (
            <Button variant="outline" disabled className="h-11 sm:h-9">
                {children}
            </Button>
        );
    }

    return (
        <Button asChild variant="outline" className="h-11 sm:h-9">
            <Link href={href}>{children}</Link>
        </Button>
    );
}

const formOptions = { preserveScroll: true, preserveState: true } as const;

/**
 * Una foto con sus dorsales: confirmar o descartar lo que sugirió el OCR,
 * corregir un número, agregar uno a mano o marcarla sin dorsal visible.
 */
export function PhotoBibCard({
    eventId,
    photo: received,
    routes,
    bibRange,
    bibDigits = null,
}: {
    eventId: number;
    photo: BibReviewPhoto;
    routes: BibRoutes;
    /** Rango de dorsales del evento, si tiene. */
    bibRange: [number, number] | null;
    /** Cifras de los dorsales si se imprimen con ceros (1.34). */
    bibDigits?: number | null;
}) {
    // Los números como se imprimen en el evento («005», 1.34). Las acciones
    // van por el id de la lectura, no por el número.
    const photo = {
        ...received,
        bibs: received.bibs.map((bib) => ({
            ...bib,
            number: formatBib(bib.number, bibDigits),
        })),
    };
    const shown = (bib: number) => formatBib(bib, bibDigits);
    const [correcting, setCorrecting] = useState<PhotoBib | null>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const errorBag = `photo-${photo.id}`;
    const fieldId = `bib-${photo.id}`;
    const errorId = `bib-error-${photo.id}`;
    // Errores de confirmar, descartar o marcar (la foto ya no está lista, por ejemplo).
    const photoError = (
        usePage().props.errors as unknown as Partial<
            Record<string, Partial<Record<string, string>>>
        >
    )[errorBag]?.photo;
    const hasConfirmed = photo.bibs.some((bib) => bib.status === 'confirmed');
    const time = formatCameraTime(photo.takenAt);

    const startCorrecting = (bib: PhotoBib) => {
        setCorrecting(bib);
        inputRef.current?.focus();
    };

    return (
        <li className="flex flex-col overflow-hidden rounded-lg border bg-card">
            <BibPhotoThumb photo={photo} />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="grid min-w-0 gap-0.5">
                    <p className="truncate text-figure text-sm font-medium">
                        {photo.name}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {[`Foto de ${photo.photographer}`, time]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </div>

                {photo.bibs.length > 0 && (
                    <ul className="grid gap-1" aria-label="Dorsales de la foto">
                        {photo.bibs.map((bib) => (
                            <BibRow
                                key={bib.id}
                                bib={bib}
                                eventId={eventId}
                                photoId={photo.id}
                                routes={routes}
                                errorBag={errorBag}
                                bibRange={bibRange}
                                bibDigits={bibDigits}
                                onCorrect={() => startCorrecting(bib)}
                            />
                        ))}
                    </ul>
                )}

                <Form
                    {...routes.store.form([eventId, photo.id])}
                    errorBag={errorBag}
                    options={formOptions}
                    resetOnSuccess
                    onSuccess={() => setCorrecting(null)}
                    className="grid gap-2"
                >
                    {({ processing, errors }) => {
                        const error = errors.bib_number ?? errors.replaces;

                        return (
                            <>
                                <Label htmlFor={fieldId}>
                                    {correcting
                                        ? `Corregir el ${correcting.number} por`
                                        : 'Agregar dorsal'}
                                </Label>
                                {correcting && (
                                    <input
                                        type="hidden"
                                        name="replaces"
                                        value={correcting.id}
                                    />
                                )}
                                <div className="flex gap-2">
                                    <Input
                                        ref={inputRef}
                                        id={fieldId}
                                        name="bib_number"
                                        inputMode="numeric"
                                        autoComplete="off"
                                        enterKeyHint="done"
                                        maxLength={20}
                                        placeholder={
                                            bibRange
                                                ? `Del ${shown(bibRange[0])} al ${shown(bibRange[1])}`
                                                : 'Número'
                                        }
                                        aria-invalid={error ? true : undefined}
                                        aria-describedby={
                                            error ? errorId : undefined
                                        }
                                        className="h-11 text-figure sm:h-9"
                                    />
                                    <Button
                                        variant="secondary"
                                        disabled={processing}
                                        className="h-11 sm:h-9"
                                    >
                                        {correcting ? 'Corregir' : 'Agregar'}
                                    </Button>
                                    {correcting && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() => setCorrecting(null)}
                                            className="h-11 sm:h-9"
                                        >
                                            Cancelar
                                        </Button>
                                    )}
                                </div>
                                <InputError id={errorId} message={error} />
                            </>
                        );
                    }}
                </Form>

                <InputError message={photoError} />

                {photo.withoutBib ? (
                    <div className="mt-auto flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                        <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                            <EyeOff aria-hidden className="size-4" />
                            Revisada sin dorsal visible
                        </p>
                        <Form
                            {...routes.withoutBib.destroy.form([
                                eventId,
                                photo.id,
                            ])}
                            errorBag={errorBag}
                            options={formOptions}
                        >
                            {({ processing }) => (
                                <Button
                                    variant="ghost"
                                    disabled={processing}
                                    className="h-11 sm:h-9"
                                >
                                    Volver a pendientes
                                </Button>
                            )}
                        </Form>
                    </div>
                ) : (
                    !hasConfirmed && (
                        <Form
                            {...routes.withoutBib.store.form([
                                eventId,
                                photo.id,
                            ])}
                            errorBag={errorBag}
                            options={formOptions}
                            className="mt-auto border-t pt-3"
                        >
                            {({ processing }) => (
                                <Button
                                    variant="ghost"
                                    disabled={processing}
                                    className="h-11 sm:h-9"
                                >
                                    <EyeOff aria-hidden />
                                    Sin dorsal visible
                                </Button>
                            )}
                        </Form>
                    )
                )}
            </div>
        </li>
    );
}

/**
 * Desde esta confianza el OCR confirma solo (BibReader::CONFIRMED_BPS); una
 * lectura confirmada por debajo la confirmó la cara.
 */
const OCR_CONFIRMED_BPS = 8000;

/**
 * «Sugerido · 71 %», «Leído · 97 %», «Puesto a mano», «Por cara»,
 * «Descartado». Lo que cambió la identificación por cara (1.11c) no tiene
 * quién lo revisó.
 */
function describeBib(
    bib: PhotoBib,
    bibRange: [number, number] | null,
    bibDigits: number | null,
): string {
    const confidence =
        bib.confidence === null ? null : formatBps(bib.confidence);
    const by = bib.reviewedBy ? ` por ${bib.reviewedBy}` : '';
    const number = Number(bib.number);

    // Leído antes de que el evento tuviera este rango (el «2026» del año).
    if (
        bib.status === 'rejected' &&
        !bib.reviewedBy &&
        bib.source === 'ocr' &&
        bibRange !== null &&
        (number < bibRange[0] || number > bibRange[1])
    ) {
        return 'Fuera del rango del evento';
    }

    // Con dorsales de 3 cifras, el «6» suelto que leyó el OCR no es el 006 (1.34).
    if (
        bib.status === 'rejected' &&
        !bib.reviewedBy &&
        bib.source === 'ocr' &&
        isShortReading(bib.detectedText ?? null, bibDigits)
    ) {
        return 'Menos cifras que los dorsales';
    }

    if (bib.status === 'rejected') {
        return bib.reviewedBy ? `Descartado${by}` : 'Descartado por la cara';
    }

    if (bib.source === 'face') {
        if (bib.status === 'suggested') {
            return 'Sugerido por cara';
        }

        return bib.reviewedBy ? `Confirmado${by}` : 'Por cara';
    }

    if (bib.status === 'suggested') {
        return `Sugerido · ${confidence}`;
    }

    if (bib.source === 'manual') {
        return `Puesto a mano${by}`;
    }

    if (bib.reviewedBy) {
        return `Confirmado${by} · ${confidence}`;
    }

    return bib.confidence !== null && bib.confidence < OCR_CONFIRMED_BPS
        ? `Confirmado por cara · ${confidence}`
        : `Leído · ${confidence}`;
}

function BibRow({
    bib,
    eventId,
    photoId,
    routes,
    errorBag,
    bibRange,
    bibDigits,
    onCorrect,
}: {
    bib: PhotoBib;
    eventId: number;
    photoId: number;
    routes: BibRoutes;
    errorBag: string;
    bibRange: [number, number] | null;
    bibDigits: number | null;
    onCorrect: () => void;
}) {
    const rejected = bib.status === 'rejected';
    const args = [eventId, photoId, bib.id] as [number, number, number];

    return (
        // min-w-0: sin él, la fila de la descripción más larga ensancha la
        // columna del grid y la tarjeta recorta la ✕ de todas las filas.
        <li className="flex min-h-11 min-w-0 items-center gap-3 sm:min-h-9">
            <span
                className={cn(
                    'shrink-0 text-figure text-base font-medium',
                    rejected && 'text-muted-foreground line-through',
                )}
            >
                {bib.number}
            </span>
            {bib.sold && bib.status === 'suggested' && (
                <Badge variant="secondary" className="shrink-0">
                    Vendido
                </Badge>
            )}
            <span className="min-w-0 flex-1 truncate text-xs text-muted-foreground">
                {describeBib(bib, bibRange, bibDigits)}
            </span>
            <div className="flex shrink-0">
                {bib.status !== 'confirmed' && (
                    <IconAction
                        form={routes.confirm.form(args)}
                        errorBag={errorBag}
                        icon={rejected ? RotateCcw : Check}
                        label={
                            rejected
                                ? `Volver a confirmar el dorsal ${bib.number}`
                                : `Confirmar el dorsal ${bib.number}`
                        }
                    />
                )}
                {!rejected && (
                    <>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            onClick={onCorrect}
                            aria-label={`Corregir el dorsal ${bib.number}`}
                            title={`Corregir el dorsal ${bib.number}`}
                            className="size-11 sm:size-9"
                        >
                            <Pencil />
                        </Button>
                        <IconAction
                            form={routes.reject.form(args)}
                            errorBag={errorBag}
                            icon={X}
                            label={`Descartar el dorsal ${bib.number}`}
                        />
                    </>
                )}
            </div>
        </li>
    );
}

function IconAction({
    form,
    errorBag,
    icon: Icon,
    label,
}: {
    form: ReturnType<BibRoutes['confirm']['form']>;
    errorBag: string;
    icon: ComponentType<{ className?: string }>;
    label: string;
}) {
    return (
        <Form {...form} errorBag={errorBag} options={formOptions}>
            {({ processing }) => (
                <Button
                    variant="ghost"
                    size="icon"
                    disabled={processing}
                    aria-label={label}
                    title={label}
                    className="size-11 sm:size-9"
                >
                    <Icon />
                </Button>
            )}
        </Form>
    );
}

/**
 * Recuadros de los dorsales sobre la foto: esquinas quietas (docs/BRAND.md
 * §9.4), en papel para que se vean sobre cualquier foto. Los descartados
 * no se marcan. Con la lupa, `scale` compensa el zoom para que el trazo y
 * el número conserven su tamaño.
 */
function BibBoxes({ bibs, scale = 1 }: { bibs: BoxedBib[]; scale?: number }) {
    return bibs.map(({ id, number, status, bbox }) =>
        bbox === null || status === 'rejected' ? null : (
            <FrameCorners
                key={id}
                size={8 / scale}
                stroke={2 / scale}
                className="pointer-events-none absolute [&_span]:border-paper"
                style={{
                    left: `${bbox.left * 100}%`,
                    top: `${bbox.top * 100}%`,
                    width: `${bbox.width * 100}%`,
                    height: `${bbox.height * 100}%`,
                }}
            >
                <span
                    className="absolute top-full left-0 flex origin-top-left items-center gap-1 rounded-sm bg-graphite-950/80 px-1 text-exif whitespace-nowrap text-paper"
                    style={{
                        marginTop: 4 / scale,
                        transform: `scale(${1 / scale})`,
                    }}
                >
                    {status === 'suggested' && (
                        <CircleHelp aria-hidden className="size-3" />
                    )}
                    {number}
                </span>
            </FrameCorners>
        ),
    );
}

/**
 * La foto entera, sin recortar (el dorsal puede estar en una orilla), en
 * una caja 4:3 con su proporción. Al tocarla se amplía la versión para OCR,
 * con lupa (BibPhotoZoom). También la usa «Mis fotos» del fotógrafo (1.17b),
 * solo para verla.
 */
export function BibPhotoThumb({
    photo,
    children,
}: {
    photo: BibPhotoView;
    /** Lo que va sobre la caja cuando no hay miniatura (en proceso, error). */
    children?: ReactNode;
}) {
    const ratio =
        photo.width && photo.height ? photo.width / photo.height : 3 / 2;
    const thumb = (
        <div className="flex aspect-[4/3] items-center justify-center bg-muted">
            {photo.thumbUrl && (
                <div
                    className={cn(
                        'relative',
                        ratio >= 4 / 3 ? 'w-full' : 'h-full',
                    )}
                    style={{ aspectRatio: ratio }}
                >
                    <img
                        src={photo.thumbUrl}
                        alt=""
                        loading="lazy"
                        decoding="async"
                        className="size-full object-contain"
                    />
                    <BibBoxes bibs={photo.bibs} />
                </div>
            )}
            {children}
        </div>
    );

    if (!photo.zoomUrl) {
        return thumb;
    }

    return (
        <Dialog>
            <DialogTrigger asChild>
                <button
                    type="button"
                    className="group relative block w-full outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    {thumb}
                    <span className="absolute top-2 right-2 flex size-9 items-center justify-center rounded-md bg-graphite-950/70 text-paper transition-opacity duration-(--motion-instant) group-hover:opacity-100 sm:opacity-0 sm:group-focus-visible:opacity-100">
                        <Maximize2 aria-hidden className="size-4" />
                    </span>
                    <span className="sr-only">Ampliar {photo.name}</span>
                </button>
            </DialogTrigger>
            <DialogContent
                className="max-w-none gap-3 p-3 sm:max-w-none"
                // La foto entra entera: hasta el 70 % del alto de la pantalla.
                style={{ width: `min(96vw, calc(70vh * ${ratio} + 1.5rem))` }}
            >
                <DialogTitle className="text-figure text-sm">
                    {photo.name}
                </DialogTitle>
                <DialogDescription className="sr-only">
                    Foto ampliada sin marca de agua, para leer el dorsal.
                </DialogDescription>
                <BibPhotoZoom
                    src={photo.zoomUrl}
                    alt={`Foto ${photo.name} ampliada`}
                    ratio={ratio}
                >
                    {(scale) => <BibBoxes bibs={photo.bibs} scale={scale} />}
                </BibPhotoZoom>
            </DialogContent>
        </Dialog>
    );
}
