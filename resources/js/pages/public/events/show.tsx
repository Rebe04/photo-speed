import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Hash } from 'lucide-react';
import { useState } from 'react';
import SelfieSearchController from '@/actions/App/Http/Controllers/PublicEvents/SelfieSearchController';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { Viewfinder } from '@/components/photo/viewfinder';
import { BibSearch } from '@/components/public/bib-search';
import { PackagePrice } from '@/components/public/package-price';
import { SalesOpeningNotice } from '@/components/public/sales-opening-notice';
import { SelfieSearch } from '@/components/public/selfie-search';
import { SponsoredOffer } from '@/components/public/sponsored-offer';
import { Button } from '@/components/ui/button';
import {
    formatCameraTime,
    formatDeadline,
    formatEventDate,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import events from '@/routes/events';
import type { EventPhoto, PublicEvent } from '@/types/media';

type EventShowProps = {
    event: PublicEvent;
    /** Nombres de quienes tienen fotos en el evento. */
    photographers: string[];
    /** Fotos de muestra, con marca de agua. */
    gallery: EventPhoto[];
};

/**
 * Página pública del evento (EventPageController@show): la búsqueda por
 * selfie es la acción principal y el buscador por dorsal se abre desde un
 * botón secundario. Si el evento no tiene búsqueda por selfie, el dorsal
 * queda a la vista. En un evento sin dorsales (1.23) el enlace lleva a todas
 * las fotos del evento.
 */
export default function EventShow({
    event,
    photographers,
    gallery,
}: EventShowProps) {
    // Un dorsal rechazado vuelve con su error: el buscador abre para mostrarlo.
    const bibError = usePage().props.errors?.dorsal ?? null;
    const [bibOpen, setBibOpen] = useState(bibError !== null);
    const startTime = event.startTime
        ? formatCameraTime(`${event.date}T${event.startTime}:00`, false)
        : null;

    return (
        <>
            <Head title={event.name} />

            <div className="mx-auto grid max-w-7xl gap-8 lg:grid-cols-[minmax(0,1fr)_400px] lg:gap-12 lg:px-10 lg:py-10">
                <div>
                    {event.cover && (
                        <Viewfinder
                            credit={event.cover.credit}
                            className="aspect-[5/4] w-full lg:aspect-[16/10] lg:rounded-sm"
                        >
                            <ResponsiveImage
                                picture={event.cover}
                                // Debe coincidir con EventPageController::COVER_SIZES.
                                sizes="(min-width: 1024px) 800px, 100vw"
                                priority
                                className="absolute inset-0 size-full object-cover"
                            />
                        </Viewfinder>
                    )}

                    <header className="px-4 pt-6 sm:px-6 lg:px-0">
                        <p className="text-exif text-muted-foreground">
                            {event.sport}
                        </p>
                        <h1 className="mt-2 font-display text-4xl leading-[0.95] font-extrabold tracking-tight uppercase font-stretch-semi-expanded sm:text-6xl">
                            {event.name}
                        </h1>
                        <p className="mt-3 text-foreground/85 first-letter:uppercase">
                            {formatEventDate(event.date)}
                            {startTime && `, ${startTime}`}
                        </p>
                        <p className="text-foreground/85">
                            {event.venue} · {event.city}
                        </p>

                        <dl
                            className={cn(
                                'mt-6 grid gap-4 border-y border-border py-4',
                                event.usesBibs ? 'grid-cols-3' : 'grid-cols-2',
                            )}
                        >
                            <div>
                                <dt className="text-exif text-muted-foreground">
                                    Fotos
                                </dt>
                                <dd className="mt-1 text-2xl">
                                    <NumberRoll
                                        value={event.photoCount}
                                        format="thousands"
                                        rollOnMount
                                    />
                                </dd>
                            </div>
                            <div>
                                <dt className="text-exif text-muted-foreground">
                                    Fotógrafos
                                </dt>
                                <dd className="mt-1 text-2xl">
                                    <NumberRoll
                                        value={photographers.length}
                                        rollOnMount
                                    />
                                </dd>
                            </div>
                            {event.usesBibs && (
                                <div>
                                    <dt className="text-exif text-muted-foreground">
                                        Sin identificar
                                    </dt>
                                    <dd className="mt-1 text-2xl">
                                        <NumberRoll
                                            value={event.unidentifiedCount}
                                            format="thousands"
                                            rollOnMount
                                        />
                                    </dd>
                                </div>
                            )}
                        </dl>
                        {photographers.length > 0 && (
                            <p className="mt-3 text-sm text-muted-foreground">
                                Fotos tomadas por{' '}
                                {new Intl.ListFormat('es', {
                                    type: 'conjunction',
                                }).format(photographers)}
                                .
                            </p>
                        )}
                    </header>
                </div>

                {/* La búsqueda es la acción principal: en escritorio queda fija a la vista. */}
                <aside className="px-4 sm:px-6 lg:px-0">
                    <div className="flex flex-col gap-5 rounded-lg border border-border bg-card p-5 lg:sticky lg:top-24">
                        <div>
                            <h2 className="font-display text-xl font-bold font-stretch-semi-expanded">
                                Encuentra tus fotos
                            </h2>
                            {event.showsPhotos && event.photoCount === 0 && (
                                <p className="mt-2 text-sm text-muted-foreground">
                                    Las fotos aparecen aquí después de la
                                    carrera, a medida que los fotógrafos las
                                    suben.
                                </p>
                            )}
                        </div>
                        {/* Antes de abrir las ventas y sin preventa, solo el aviso (1.33). */}
                        {!event.showsPhotos ? (
                            <SalesOpeningNotice opensAt={event.salesOpensAt} />
                        ) : event.usesBibs && event.selfieSearch ? (
                            // El selfie es la acción principal; el dorsal se
                            // abre desde el botón secundario.
                            <>
                                <SelfieSearch
                                    primary
                                    action={SelfieSearchController.store.url(
                                        event.slug,
                                    )}
                                />
                                <p
                                    aria-hidden
                                    className="-my-2 flex items-center gap-3 text-exif text-muted-foreground before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border"
                                >
                                    o
                                </p>
                                {bibOpen ? (
                                    <BibSearch
                                        autoFocus={!bibError}
                                        action={events.results.url(event.slug)}
                                        range={event.bibRange}
                                    />
                                ) : (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="lg"
                                        className="h-12 w-full bg-transparent text-base"
                                        onClick={() => setBibOpen(true)}
                                    >
                                        <Hash />
                                        Buscar por dorsal
                                    </Button>
                                )}
                            </>
                        ) : event.usesBibs ? (
                            <BibSearch
                                action={events.results.url(event.slug)}
                                range={event.bibRange}
                            />
                        ) : (
                            event.selfieSearch && (
                                <SelfieSearch
                                    primary
                                    action={SelfieSearchController.store.url(
                                        event.slug,
                                    )}
                                />
                            )
                        )}

                        {event.salesEnded ? (
                            <p className="border-t border-border pt-4 text-sm text-muted-foreground">
                                Las ventas de este evento cerraron
                                {event.salesEndAt &&
                                    ` el ${formatDeadline(event.salesEndAt)}`}
                                . Todavía puedes ver las fotos.
                            </p>
                        ) : event.sponsored ? (
                            // Patrocinado (1.28): sin precios.
                            <SponsoredOffer />
                        ) : (
                            <dl className="flex flex-col gap-2 border-t border-border pt-4 text-sm">
                                <div className="flex items-baseline justify-between">
                                    <dt className="text-muted-foreground">
                                        Foto suelta
                                    </dt>
                                    <dd className="text-figure">
                                        {formatFigure(event.photoPrice, 'cop')}
                                    </dd>
                                </div>
                                <div className="flex items-baseline justify-between gap-3">
                                    <dt>Paquete: todas tus fotos</dt>
                                    <dd className="text-right">
                                        <PackagePrice event={event} />
                                    </dd>
                                </div>
                                {/* Antes de abrir, con preventa: solo el paquete (1.33). */}
                                {event.showsPhotos && !event.salesOpen && (
                                    <div className="text-xs text-muted-foreground">
                                        <dt className="sr-only">Ahora</dt>
                                        <dd>
                                            Por ahora solo se vende el paquete
                                            en preventa. Las fotos sueltas,
                                            cuando abran las ventas.
                                        </dd>
                                    </div>
                                )}
                            </dl>
                        )}

                        {event.showsPhotos && event.unidentifiedCount > 0 && (
                            <Link
                                href={events.unidentified(event.slug)}
                                className="-my-2 inline-flex min-h-11 items-center gap-2 text-sm text-foreground/85 hover:text-foreground"
                            >
                                {event.usesBibs
                                    ? '¿Tu dorsal no se ve? Revisa las fotos sin identificar'
                                    : 'Ver todas las fotos del evento'}
                                <ArrowRight
                                    aria-hidden
                                    className="size-4 shrink-0"
                                />
                            </Link>
                        )}
                    </div>
                </aside>
            </div>

            {gallery.length > 0 && (
                <section className="mx-auto max-w-7xl px-4 pt-12 pb-16 sm:px-6 lg:px-10">
                    <h2 className="font-display text-2xl font-extrabold uppercase font-stretch-semi-expanded">
                        Así se ven las fotos
                    </h2>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {event.sponsored
                            ? 'Las vistas previas llevan marca de agua. Al descargarlas, recibes la foto original sin marca.'
                            : 'Las vistas previas llevan marca de agua. Al comprar, descargas la foto original sin marca.'}
                    </p>
                    <ul className="mt-6 grid grid-cols-3 gap-1.5 sm:gap-3 lg:grid-cols-6">
                        {gallery.map((photo, index) => (
                            <li
                                key={photo.id}
                                className="aspect-[2/3] overflow-hidden rounded-sm bg-muted"
                            >
                                <ResponsiveImage
                                    picture={photo.image}
                                    sizes="(min-width: 1024px) 200px, 33vw"
                                    reveal="normal"
                                    index={index}
                                    className="size-full object-cover"
                                />
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </>
    );
}
