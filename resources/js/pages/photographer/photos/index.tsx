import { Form, Head, Link, router } from '@inertiajs/react';
import { Images, Search, Upload, X } from 'lucide-react';
import type { ReactNode } from 'react';
import PhotoUploadController from '@/actions/App/Http/Controllers/Photographer/PhotoUploadController';
import { EmptyState } from '@/components/empty-state';
import { NumberRoll } from '@/components/motion/number-roll';
import { MyPhotoCard } from '@/components/photo/my-photo-card';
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
import { formatEventDate, formatShortDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index as photographerEvents } from '@/routes/photographer/events';
import { index as myPhotos } from '@/routes/photographer/photos';
import type { MyPhotoFilter, MyPhotosProps } from '@/types/photos';

type EventProps = Extract<MyPhotosProps, { event: object }>;

const filters: {
    key: MyPhotoFilter;
    label: string;
    hint: string;
    empty: { title: string; description: string };
}[] = [
    {
        key: 'all',
        label: 'Todas',
        hint: 'Todas las fotos que subiste a este evento, en el orden en que las tomaste.',
        empty: {
            title: 'Aún no has subido fotos a este evento',
            description:
                'Cuando las subas, aparecen aquí con sus dorsales a medida que los identificamos.',
        },
    },
    {
        key: 'identified',
        label: 'Identificadas',
        hint: 'Ya tienen dorsal: le aparecen al competidor que busca su número.',
        empty: {
            title: 'Todavía no hay fotos identificadas',
            description:
                'Cuando leamos un dorsal, o el organizador lo confirme, la foto aparece aquí.',
        },
    },
    {
        key: 'unidentified',
        label: 'Sin identificar',
        hint: 'Todavía no tienen un dorsal confirmado. Se venden sueltas en el apartado de fotos sin identificar del evento, y el organizador las va identificando.',
        empty: {
            title: 'Ninguna foto sin identificar',
            description:
                'Todas tus fotos listas tienen dorsal, o siguen en proceso.',
        },
    },
    {
        key: 'processing',
        label: 'En proceso',
        hint: 'Las estamos preparando y leyendo sus dorsales. Suelen estar listas en unos minutos.',
        empty: {
            title: 'No hay fotos en proceso',
            description:
                'Todas las fotos que subiste ya pasaron por el proceso.',
        },
    },
    {
        key: 'failed',
        label: 'Con error',
        hint: 'No pudimos leer estos archivos como fotos. No ocupan cupo: revísalos y vuélvelos a subir si hace falta.',
        empty: {
            title: 'Ninguna foto con error',
            description: 'Todos los archivos que subiste se pudieron leer.',
        },
    },
];

/** Apartados que dependen de los dorsales: no van en un evento sin ellos (1.23). */
const byBib: MyPhotoFilter[] = ['identified', 'unidentified'];

/**
 * «Mis fotos» (GetPhotographerPhotos, tarea 1.17b): las fotos que el
 * fotógrafo subió a cada evento, solo las suyas y solo para verlas. Los
 * dorsales los identifican el organizador y el admin (§12, decisión 16).
 * No muestra ventas: eso está en «Fotos vendidas».
 */
export default function MyPhotos(props: MyPhotosProps) {
    const { events } = props;

    const chooseEvent = (value: string) => {
        router.get(myPhotos({ query: { event: value } }));
    };

    return (
        <>
            <Head title="Mis fotos" />

            <div className="flex flex-1 flex-col gap-6 p-4 lg:p-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div className="min-w-0">
                        <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                            Mis fotos
                        </h1>
                        {props.event && (
                            <p className="mt-1 text-muted-foreground">
                                {props.event.name} ·{' '}
                                {formatEventDate(props.event.date)}
                            </p>
                        )}
                    </div>

                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        {props.event && events.length > 1 && (
                            <Select
                                value={String(props.event.id)}
                                onValueChange={chooseEvent}
                            >
                                <SelectTrigger
                                    aria-label="Evento"
                                    className="h-11 w-full sm:w-72"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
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
                        )}
                        {props.event?.uploadOpen && (
                            <Button asChild className="h-12 sm:h-11">
                                <Link
                                    href={PhotoUploadController.create(
                                        props.event.slug,
                                    )}
                                >
                                    <Upload aria-hidden />
                                    Subir fotos
                                </Link>
                            </Button>
                        )}
                    </div>
                </header>

                {props.event === null ? (
                    <EmptyState
                        icon={Images}
                        title="Aún no tienes fotos"
                        description="Cuando te inscribas en un evento y subas tus fotos, aparecen aquí con sus dorsales."
                        actions={
                            <Button asChild className="h-11">
                                <Link href={photographerEvents()}>
                                    Ver eventos
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <EventPhotos {...props} />
                )}
            </div>
        </>
    );
}

function EventPhotos({
    event,
    filter,
    bib,
    counts,
    duplicates,
    photos,
    pagination,
}: EventProps) {
    const current = filters.find((item) => item.key === filter) ?? filters[0];
    const eventQuery = { event: event.id };
    const opened = (key: MyPhotoFilter) => bib === null && key === filter;
    // Los apartados vacíos sobran, salvo «Todas» y el que está abierto. Sin
    // dorsales (1.23) tampoco van los de identificadas y sin identificar.
    const visibleFilters = filters.filter(
        (item) =>
            (event.usesBibs || !byBib.includes(item.key) || opened(item.key)) &&
            (item.key === 'all' || counts[item.key] > 0 || opened(item.key)),
    );
    const hint =
        !event.usesBibs && current.key === 'processing'
            ? 'Las estamos preparando. Suelen estar listas en unos minutos.'
            : current.hint;

    return (
        <div className="grid gap-6">
            {counts.all > 0 && (
                <div className="grid gap-4">
                    <p className="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                        <NumberRoll
                            value={counts.all}
                            format="thousands"
                            className="text-3xl font-medium"
                        />
                        <span className="text-muted-foreground">
                            {counts.all === 1 ? 'foto subida' : 'fotos subidas'}
                            {duplicates > 0 &&
                                ` · ${duplicates} ${duplicates === 1 ? 'repetida descartada' : 'repetidas descartadas'}, sin ocupar cupo`}
                        </span>
                    </p>

                    {event.usesBibs && (
                        <BibSearch eventId={event.id} bib={bib} />
                    )}

                    {bib === null && (
                        <div className="grid gap-3">
                            <nav aria-label="Apartados de fotos">
                                <ul className="flex flex-wrap gap-2">
                                    {visibleFilters.map((item) => {
                                        const active = item.key === filter;

                                        return (
                                            <li key={item.key}>
                                                <Link
                                                    href={myPhotos({
                                                        query:
                                                            item.key === 'all'
                                                                ? eventQuery
                                                                : {
                                                                      ...eventQuery,
                                                                      filter: item.key,
                                                                  },
                                                    })}
                                                    preserveScroll
                                                    aria-current={
                                                        active
                                                            ? 'page'
                                                            : undefined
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
                                {hint}
                                {event.usesBibs &&
                                    ' Los dorsales los identifican el organizador y el admin: si ves uno equivocado, avísale al organizador.'}
                            </p>
                        </div>
                    )}
                </div>
            )}

            {photos.length === 0 ? (
                bib !== null ? (
                    <EmptyState
                        icon={Search}
                        title={`Ninguna de tus fotos tiene el dorsal ${bib}`}
                        description="Puede estar entre tus fotos sin identificar o en proceso: aparece aquí cuando el dorsal se confirme."
                        actions={
                            <Button asChild variant="outline" className="h-11">
                                <Link href={myPhotos({ query: eventQuery })}>
                                    Ver todas mis fotos
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <EmptyState
                        icon={Images}
                        title={current.empty.title}
                        description={current.empty.description}
                        actions={
                            filter === 'all' && event.uploadOpen ? (
                                <Button asChild className="h-11">
                                    <Link
                                        href={PhotoUploadController.create(
                                            event.slug,
                                        )}
                                    >
                                        <Upload aria-hidden />
                                        Subir fotos
                                    </Link>
                                </Button>
                            ) : undefined
                        }
                    />
                )
            ) : (
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5">
                    {photos.map((photo) => (
                        <li key={photo.id} className="min-w-0">
                            <MyPhotoCard photo={photo} className="h-full" />
                        </li>
                    ))}
                </ul>
            )}

            {pagination.lastPage > 1 && (
                <nav
                    aria-label="Páginas"
                    className="flex items-center justify-between gap-3"
                >
                    <PageLink href={pagination.prevUrl}>Anterior</PageLink>
                    <p className="text-sm text-muted-foreground">
                        <span className="text-figure">
                            {pagination.from}–{pagination.to}
                        </span>{' '}
                        de{' '}
                        <span className="text-figure">{pagination.total}</span>
                    </p>
                    <PageLink href={pagination.nextUrl}>Siguiente</PageLink>
                </nav>
            )}
        </div>
    );
}

/**
 * Buscar un dorsal entre las fotos del fotógrafo, por si un competidor le
 * pregunta por las suyas. Solo encuentra los confirmados.
 */
function BibSearch({ eventId, bib }: { eventId: number; bib: string | null }) {
    return (
        <Form
            {...myPhotos.form()}
            // La búsqueda reemplaza el apartado: la URL solo lleva el evento y el dorsal.
            transform={(data) => ({ event: eventId, bib: data.bib })}
            className="flex max-w-md flex-col gap-2"
        >
            <Label htmlFor="bib-search">Buscar un dorsal</Label>
            <div className="flex gap-2">
                <Input
                    // Se vacía al quitar la búsqueda.
                    key={bib ?? ''}
                    id="bib-search"
                    name="bib"
                    type="search"
                    inputMode="numeric"
                    autoComplete="off"
                    enterKeyHint="search"
                    maxLength={20}
                    defaultValue={bib ?? ''}
                    placeholder="Número"
                    className="h-11 text-figure sm:h-9"
                />
                <Button variant="secondary" className="h-11 sm:h-9">
                    <Search aria-hidden />
                    Buscar
                </Button>
            </div>
            {bib !== null && (
                <p className="flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground">
                    Tus fotos con el dorsal{' '}
                    <span className="text-figure font-medium text-foreground">
                        {bib}
                    </span>
                    <Link
                        href={myPhotos({ query: { event: eventId } })}
                        className="inline-flex min-h-11 items-center gap-1 text-foreground underline underline-offset-4 sm:min-h-9"
                    >
                        <X aria-hidden className="size-4" />
                        Quitar búsqueda
                    </Link>
                </p>
            )}
        </Form>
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
            <Button variant="outline" disabled className="h-11 bg-transparent">
                {children}
            </Button>
        );
    }

    return (
        <Button asChild variant="outline" className="h-11 bg-transparent">
            <Link href={href}>{children}</Link>
        </Button>
    );
}

MyPhotos.layout = {
    breadcrumbs: [{ title: 'Mis fotos', href: myPhotos() }],
};
