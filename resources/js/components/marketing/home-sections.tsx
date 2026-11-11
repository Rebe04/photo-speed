import { Link, usePage } from '@inertiajs/react';
import { m, useInView, useReducedMotionConfig } from 'motion/react';
import { Calendar, Camera, Search, ShoppingBag } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FocusBrackets } from '@/components/motion/focus-brackets';
import { formatFigure } from '@/components/motion/number-roll';
import { SpeedReveal } from '@/components/motion/speed-reveal';
import { PhotoCredit } from '@/components/photo/photo-credit';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatShortDate } from '@/lib/format';
import { adaptTransition, rise, staggerDelay, transition } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { register } from '@/routes';
import type { BibBox, EventSummary, Picture } from '@/types/media';

const SPORTS = [
    'Todos',
    'Running',
    'Ciclismo',
    'Natación',
    'Patinaje',
    'Fútbol',
    'Triatlón',
];

const sectionTitle =
    'font-display text-3xl font-extrabold tracking-tight uppercase font-stretch-semi-expanded sm:text-5xl';

function normalize(text: string): string {
    return text
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();
}

/** Entrada escalonada al entrar en pantalla, una sola vez (docs/BRAND.md §9.5). */
function Rise({
    index,
    className,
    children,
    as = 'li',
}: {
    index: number;
    className?: string;
    children: ReactNode;
    as?: 'li' | 'div';
}) {
    const reduced = useReducedMotionConfig();
    const props = {
        className,
        variants: rise,
        initial: 'hidden',
        whileInView: 'visible',
        viewport: { once: true, amount: 0.25 },
        transition: adaptTransition(
            reduced,
            transition.focus,
            staggerDelay(index % 6, 0.05),
        ),
    };

    return as === 'li' ? (
        <m.li {...props}>{children}</m.li>
    ) : (
        <m.div {...props}>{children}</m.div>
    );
}

function EventCard({ event }: { event: EventSummary }) {
    const body = (
        <>
            <div className="relative aspect-[4/5] overflow-hidden rounded-sm bg-muted">
                {event.cover && (
                    <ResponsiveImage
                        picture={event.cover}
                        sizes="(min-width: 1024px) 300px, 50vw"
                        focal={event.focal}
                        className="size-full object-cover transition-transform duration-(--motion-normal) ease-focus group-hover:scale-[1.03]"
                    />
                )}
                <div
                    aria-hidden
                    className="absolute inset-x-0 top-0 h-14 bg-linear-to-b from-graphite-950/70 to-transparent"
                />
                <p className="absolute top-2.5 left-3 text-exif text-paper/90">
                    {event.sport}
                </p>
            </div>
            <div className="flex flex-col gap-1 pt-3">
                <h3 className="font-display text-base leading-tight font-bold text-balance font-stretch-semi-condensed sm:text-lg">
                    {event.name}
                </h3>
                <p className="text-sm text-muted-foreground">
                    {formatShortDate(event.date)} · {event.city}
                </p>
                <p className="text-sm text-muted-foreground">
                    {event.photoCount === 0 ? (
                        'Todavía sin fotos'
                    ) : (
                        <>
                            <span className="text-figure text-foreground">
                                {formatFigure(event.photoCount, 'thousands')}
                            </span>{' '}
                            {event.photoCount === 1 ? 'foto' : 'fotos'}
                        </>
                    )}
                </p>
            </div>
        </>
    );

    // El crédito va fuera del enlace: puede llevar el suyo al perfil del autor.
    return (
        <div>
            <Link
                href={event.url}
                className="group block rounded-sm focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            >
                {body}
            </Link>
            {event.cover && (
                <PhotoCredit
                    credit={event.cover.credit}
                    className="pt-1 text-[10px] text-muted-foreground"
                />
            )}
        </div>
    );
}

/** Buscador de eventos y eventos recientes de varios deportes. */
export function EventsSection({ events }: { events: EventSummary[] }) {
    // «Soy fotógrafo» lleva al registro: con sesión no tiene a dónde ir (§2.1).
    const isGuest = !usePage().props.auth.user;
    const [query, setQuery] = useState('');
    const [sport, setSport] = useState('Todos');

    const visible = useMemo(() => {
        const needle = normalize(query.trim());

        return events.filter(
            (event) =>
                (sport === 'Todos' || event.sport === sport) &&
                (needle === '' ||
                    normalize(`${event.name} ${event.city}`).includes(needle)),
        );
    }, [events, query, sport]);

    return (
        <section
            id="eventos"
            className="mx-auto max-w-7xl scroll-mt-16 px-4 py-14 sm:px-6 lg:px-10 lg:py-20"
        >
            <SpeedReveal as="h2" trigger="inView" className={sectionTitle}>
                {events.length === 0 ? 'Eventos' : 'Eventos recientes'}
            </SpeedReveal>

            {events.length === 0 ? (
                <EmptyState
                    icon={Calendar}
                    title="Todavía no hay eventos publicados"
                    description="Cuando una carrera, una ruta o un partido publique sus fotos, lo vas a encontrar aquí y vas a poder buscarte con tu número de dorsal o con un selfie."
                    actions={
                        isGuest && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 bg-transparent"
                            >
                                <Link
                                    href={register({
                                        query: { como: 'fotografo' },
                                    })}
                                >
                                    Soy fotógrafo
                                </Link>
                            </Button>
                        )
                    }
                    className="mt-8"
                />
            ) : (
                <>
                    <div className="mt-6 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <label className="relative block lg:w-96">
                            <span className="sr-only">Busca tu evento</span>
                            <Search
                                aria-hidden
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                type="search"
                                value={query}
                                onChange={(event) =>
                                    setQuery(event.target.value)
                                }
                                placeholder="Busca tu evento o tu ciudad"
                                className="h-12 pl-9 text-base"
                            />
                        </label>
                        <div
                            className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0"
                            role="group"
                            aria-label="Filtrar por deporte"
                        >
                            {SPORTS.map((item) => (
                                <button
                                    key={item}
                                    type="button"
                                    aria-pressed={sport === item}
                                    onClick={() => setSport(item)}
                                    className={cn(
                                        'h-10 shrink-0 rounded-full border px-4 text-sm transition-colors duration-(--motion-instant)',
                                        sport === item
                                            ? 'border-foreground bg-foreground text-background'
                                            : 'border-border text-foreground/85 hover:border-foreground/60',
                                    )}
                                >
                                    {item}
                                </button>
                            ))}
                        </div>
                    </div>

                    {visible.length === 0 ? (
                        <p className="mt-10 text-muted-foreground">
                            No encontramos eventos con esa búsqueda. Prueba con
                            otra ciudad o con otro deporte.
                        </p>
                    ) : (
                        <ul className="mt-8 grid grid-cols-2 gap-x-3 gap-y-8 sm:gap-x-5 lg:grid-cols-3 xl:grid-cols-4">
                            {visible.map((event, index) => (
                                <Rise key={event.slug} index={index}>
                                    <EventCard event={event} />
                                </Rise>
                            ))}
                        </ul>
                    )}
                </>
            )}
        </section>
    );
}

/** Cómo funciona: tres pasos; los corchetes se cierran sobre el dorsal al entrar en pantalla. */
export function HowItWorks({
    image,
    bib,
    bibBox,
    photoPrice,
}: {
    image?: Picture;
    /** null: una foto sin dorsal, encontrada con un selfie (gestor del inicio, 1.24). */
    bib?: string | null;
    /** Dónde está el dorsal (o la cara, sin dorsal) en la foto, en fracciones: [izquierda, arriba, ancho, alto]. */
    bibBox?: BibBox | null;
    /** Precio más bajo de una foto suelta; sin él, el texto no da cifras. */
    photoPrice: number | null;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const inView = useInView(ref, { once: true, amount: 0.6 });

    const steps = [
        {
            icon: Search,
            title: 'Busca tu evento',
            text: 'Encuentra la carrera, la ruta o el partido en el que participaste.',
        },
        {
            icon: Camera,
            title: 'Escribe tu dorsal o sube un selfie',
            text: 'Leemos el número de cada foto o reconocemos tu cara, y te mostramos solo las tuyas.',
        },
        {
            icon: ShoppingBag,
            title: 'Llévate tus fotos',
            text:
                photoPrice === null
                    ? 'Una foto suelta o todas las tuyas en un paquete.'
                    : `Una foto desde ${formatFigure(photoPrice, 'cop')} o todas las tuyas en un paquete.`,
        },
    ];

    return (
        <section className="border-y border-border bg-graphite-900/40">
            <div
                className={cn(
                    'mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 lg:items-center lg:gap-16 lg:px-10 lg:py-20',
                    image && 'lg:grid-cols-2',
                )}
            >
                <div>
                    <SpeedReveal
                        as="h2"
                        trigger="inView"
                        className={sectionTitle}
                    >
                        Así de rápido
                    </SpeedReveal>
                    {/* Sin la foto del dorsal, los pasos ocupan todo el ancho. */}
                    <ol
                        className={cn(
                            'mt-8 grid gap-6',
                            !image && 'lg:grid-cols-3 lg:gap-10',
                        )}
                    >
                        {steps.map((step, index) => (
                            <li key={step.title} className="flex gap-4">
                                <span className="pt-0.5 text-figure text-sm text-muted-foreground">
                                    {String(index + 1).padStart(2, '0')}
                                </span>
                                <div>
                                    <h3 className="flex items-center gap-2 font-medium">
                                        <step.icon
                                            aria-hidden
                                            className="size-4 text-muted-foreground"
                                        />
                                        {step.title}
                                    </h3>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {step.text}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ol>
                </div>

                {image && (
                    <figure>
                        <div
                            ref={ref}
                            className="relative mx-auto aspect-square max-w-md overflow-hidden rounded-sm bg-muted"
                        >
                            <ResponsiveImage
                                picture={image}
                                sizes="(min-width: 1024px) 448px, 100vw"
                                className="size-full object-cover"
                            />
                            {/* Los corchetes se cierran sobre el dorsal: «lo leímos». */}
                            {bibBox && (
                                <FocusBrackets
                                    active={inView}
                                    size={16}
                                    delay={0.15}
                                    className="pointer-events-none absolute"
                                    style={{
                                        left: `${bibBox[0] * 100}%`,
                                        top: `${bibBox[1] * 100}%`,
                                        width: `${bibBox[2] * 100}%`,
                                        height: `${bibBox[3] * 100}%`,
                                    }}
                                />
                            )}
                        </div>
                        <figcaption className="mx-auto mt-3 flex max-w-md items-center justify-between gap-3 text-exif text-muted-foreground">
                            {bib ? (
                                <span>
                                    Dorsal leído:{' '}
                                    <span className="text-foreground">
                                        {bib}
                                    </span>
                                </span>
                            ) : (
                                <span>Encontrada con un selfie</span>
                            )}
                            <PhotoCredit credit={image.credit} />
                        </figcaption>
                    </figure>
                )}
            </div>
        </section>
    );
}

/** «Instantes»: variedad de momentos y deportes, cada foto con su crédito. */
export function MomentsSection({ moments }: { moments: Picture[] }) {
    return (
        <section className="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-10 lg:py-20">
            <SpeedReveal as="h2" trigger="inView" className={sectionTitle}>
                Instantes
            </SpeedReveal>
            <p className="mt-3 max-w-lg text-muted-foreground">
                Esfuerzo, emoción y compañía: lo que queda cuando alguien
                dispara en el momento justo.
            </p>
            <div className="mt-8 columns-2 gap-3 sm:gap-4 lg:columns-3 xl:columns-4">
                {moments.map((moment, index) => (
                    <Rise
                        key={moment.src}
                        index={index}
                        as="div"
                        className="mb-3 break-inside-avoid sm:mb-4"
                    >
                        <figure>
                            <div className="relative overflow-hidden rounded-sm bg-muted">
                                <ResponsiveImage
                                    picture={moment}
                                    sizes="(min-width: 1280px) 300px, (min-width: 1024px) 33vw, 50vw"
                                    className="h-auto w-full"
                                />
                                {moment.sport && (
                                    <p className="absolute top-2 left-2.5 rounded-sm bg-graphite-950/70 px-1.5 py-0.5 text-exif text-paper/90">
                                        {moment.sport}
                                    </p>
                                )}
                            </div>
                            <figcaption>
                                <PhotoCredit
                                    credit={moment.credit}
                                    className="pt-1.5 text-[10px] text-muted-foreground"
                                />
                            </figcaption>
                        </figure>
                    </Rise>
                ))}
            </div>
        </section>
    );
}

/**
 * Llamado para fotógrafos. Lleva al registro como fotógrafo, así que solo se
 * muestra sin sesión: una cuenta no se vuelve de fotógrafo después (§2.1).
 */
export function PhotographerCta() {
    if (usePage().props.auth.user) {
        return null;
    }

    return (
        <section className="border-t border-border">
            <div className="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-14 sm:px-6 lg:flex-row lg:items-end lg:justify-between lg:px-10 lg:py-20">
                <div className="max-w-xl">
                    <p className="text-exif text-muted-foreground">
                        Para fotógrafos
                    </p>
                    <h2 className="mt-3 font-display text-3xl font-extrabold tracking-tight uppercase font-stretch-semi-expanded sm:text-4xl">
                        Tus fotos, a quien las vivió
                    </h2>
                    <p className="mt-3 text-muted-foreground">
                        Inscríbete en los eventos de tu región, sube tus fotos y
                        cobra con una comisión baja y transparente.
                    </p>
                </div>
                <Button
                    asChild
                    variant="outline"
                    size="lg"
                    className="h-12 bg-transparent px-6 text-base"
                >
                    <Link href={register({ query: { como: 'fotografo' } })}>
                        Vende tus fotos
                    </Link>
                </Button>
            </div>
        </section>
    );
}
