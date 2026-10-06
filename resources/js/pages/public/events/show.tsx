import { Head } from '@inertiajs/react';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { Viewfinder } from '@/components/photo/viewfinder';
import { BibSearch } from '@/components/public/bib-search';
import { SelfieConsent } from '@/components/public/selfie-consent';
import { formatEventDate } from '@/lib/format';
import styleguide from '@/routes/styleguide';
import type { DemoEvent, Picture } from '@/types/media';

type EventShowProps = {
    demo: boolean;
    event?: DemoEvent;
    gallery?: Picture[];
    demoBibs?: string[];
};

export default function EventShow({
    event,
    gallery = [],
    demoBibs = [],
}: EventShowProps) {
    if (!event) {
        return (
            <p className="mx-auto max-w-7xl px-4 py-20 text-muted-foreground">
                Genera la demo con <code>php artisan demo:build</code>.
            </p>
        );
    }

    return (
        <>
            <Head title={event.name} />

            <div className="mx-auto grid max-w-7xl gap-8 lg:grid-cols-[minmax(0,1fr)_400px] lg:gap-12 lg:px-10 lg:py-10">
                <div>
                    <Viewfinder
                        credit={event.cover.credit}
                        className="aspect-[5/4] w-full lg:aspect-[16/10] lg:rounded-sm"
                    >
                        <ResponsiveImage
                            picture={event.cover}
                            sizes="(min-width: 1024px) 800px, 100vw"
                            priority
                            focal={event.coverFocal}
                            className="absolute inset-0 size-full object-cover"
                        />
                    </Viewfinder>

                    <header className="px-4 pt-6 sm:px-6 lg:px-0">
                        <p className="text-exif text-muted-foreground">
                            {event.sport} · {event.distances.join(' · ')}
                        </p>
                        <h1 className="mt-2 font-display text-4xl leading-[0.95] font-extrabold tracking-tight uppercase font-stretch-semi-expanded sm:text-6xl">
                            {event.name}
                        </h1>
                        <p className="mt-3 text-foreground/85 first-letter:uppercase">
                            {formatEventDate(event.date)} · {event.city}
                        </p>

                        <dl className="mt-6 grid grid-cols-3 gap-4 border-y border-border py-4">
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
                                        value={event.photographers.length}
                                        rollOnMount
                                    />
                                </dd>
                            </div>
                            <div>
                                <dt className="text-exif text-muted-foreground">
                                    Distancias
                                </dt>
                                <dd className="mt-1 text-figure text-2xl leading-none">
                                    {event.distances.length}
                                </dd>
                            </div>
                        </dl>
                        <p className="mt-3 text-sm text-muted-foreground">
                            Fotos de {event.photographers.join(', ')}.
                        </p>
                    </header>
                </div>

                {/* La búsqueda es la acción principal: en escritorio queda fija a la vista. */}
                <aside className="px-4 sm:px-6 lg:px-0">
                    <div className="flex flex-col gap-5 rounded-lg border border-border bg-card p-5 lg:sticky lg:top-24">
                        <h2 className="font-display text-xl font-bold font-stretch-semi-expanded">
                            Encuentra tus fotos
                        </h2>
                        <BibSearch
                            action={styleguide.results.url(event.slug)}
                            range={event.bibRange}
                            suggestions={demoBibs}
                        />
                        {event.faceSearchEnabled && (
                            <>
                                <div className="flex items-center gap-3 text-exif text-muted-foreground">
                                    <span className="h-px flex-1 bg-border" />o
                                    <span className="h-px flex-1 bg-border" />
                                </div>
                                <SelfieConsent />
                            </>
                        )}

                        <dl className="flex flex-col gap-2 border-t border-border pt-4 text-sm">
                            <div className="flex items-baseline justify-between">
                                <dt className="text-muted-foreground">
                                    Foto suelta
                                </dt>
                                <dd className="text-figure">
                                    {formatFigure(event.photoPrice, 'cop')}
                                </dd>
                            </div>
                            <div className="flex items-baseline justify-between">
                                <dt>Paquete: todas tus fotos</dt>
                                <dd className="text-figure text-base">
                                    {formatFigure(event.packagePrice, 'cop')}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </aside>
            </div>

            {gallery.length > 0 && (
                <section className="mx-auto max-w-7xl px-4 pt-12 pb-16 sm:px-6 lg:px-10">
                    <h2 className="font-display text-2xl font-extrabold uppercase font-stretch-semi-expanded">
                        Así se ven las fotos
                    </h2>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Las vistas previas llevan marca de agua. Al comprar,
                        descargas la foto original sin marca.
                    </p>
                    <ul className="mt-6 grid grid-cols-3 gap-1.5 sm:gap-3 lg:grid-cols-6">
                        {gallery.map((picture, index) => (
                            <li
                                key={picture.src}
                                className="aspect-[2/3] overflow-hidden rounded-sm bg-muted"
                            >
                                <ResponsiveImage
                                    picture={picture}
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
