import { Head, Link } from '@inertiajs/react';
import {
    AnimatePresence,
    LazyMotion,
    domMax,
    m,
    useReducedMotionConfig,
} from 'motion/react';
import { ArrowLeft, Check, CircleCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { FocusBrackets } from '@/components/motion/focus-brackets';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { BibSearch } from '@/components/public/bib-search';
import { useCart } from '@/components/public/cart';
import { PhotoViewer } from '@/components/public/photo-viewer';
import type { PhotoCartState } from '@/components/public/photo-viewer';
import { Button } from '@/components/ui/button';
import { formatCameraTime } from '@/lib/format';
import {
    adaptTransition,
    shouldAnimateItem,
    staggerDelay,
    transition,
} from '@/lib/motion';
import styleguide from '@/routes/styleguide';
import type { DemoEvent, EventPhoto } from '@/types/media';

type ResultsProps = {
    demo: boolean;
    event?: DemoEvent;
    bib: string;
    photos?: EventPhoto[];
    demoBibs?: string[];
};

/** Tiempo que se muestra la confirmación al agregar al carrito. */
const CONFIRMATION_MS = 2200;

export default function Results({
    event,
    bib,
    photos = [],
    demoBibs = [],
}: ResultsProps) {
    const cart = useCart();
    const reduced = useReducedMotionConfig();
    const [open, setOpen] = useState<number | null>(null);
    const [arrived, setArrived] = useState(false);
    const [confirmation, setConfirmation] = useState<string | null>(null);

    // Los corchetes se cierran cuando los resultados ya están en pantalla.
    useEffect(() => {
        const id = window.requestAnimationFrame(() => setArrived(true));

        return () => window.cancelAnimationFrame(id);
    }, []);

    useEffect(() => {
        if (!confirmation) {
            return;
        }

        const id = window.setTimeout(
            () => setConfirmation(null),
            CONFIRMATION_MS,
        );

        return () => window.clearTimeout(id);
    }, [confirmation]);

    if (!event) {
        return (
            <p className="mx-auto max-w-7xl px-4 py-20 text-muted-foreground">
                Genera la demo con <code>php artisan demo:build</code>.
            </p>
        );
    }

    const packageInCart = cart.hasPackage(bib);
    const separately = event.photoPrice * photos.length;
    const savings = Math.max(separately - event.packagePrice, 0);

    const cartState = (photo: EventPhoto): PhotoCartState => {
        if (packageInCart) {
            return 'in-package';
        }

        return cart.has(photo.id) ? 'in-cart' : 'available';
    };

    const addPhoto = (photo: EventPhoto) => {
        cart.add({
            id: photo.id,
            kind: 'photo',
            label: `Foto · dorsal ${bib} · ${formatCameraTime(photo.exif.takenAt)}`,
            price: event.photoPrice,
            bib,
            thumb: photo.image,
        });
        setConfirmation('Foto agregada al carrito');
    };

    const addPackage = () => {
        cart.add({
            id: `package-${bib}`,
            kind: 'package',
            label: `Paquete · dorsal ${bib} · ${photos.length} fotos`,
            price: event.packagePrice,
            bib,
            thumb: photos[0]?.image,
        });
        setConfirmation('Paquete agregado al carrito');
    };

    return (
        // El arrastre del visor necesita domMax. Se carga solo en esta página
        // (Inertia separa cada página en su propio chunk).
        <LazyMotion features={domMax}>
            <Head title={`Dorsal ${bib} · ${event.name}`} />

            <div className="mx-auto max-w-7xl px-4 pt-6 pb-40 sm:px-6 lg:px-10 lg:pt-10">
                <Link
                    href={styleguide.event(event.slug)}
                    className="inline-flex h-11 items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft aria-hidden className="size-4" />
                    {event.name}
                </Link>

                <header className="mt-2 flex flex-col gap-2">
                    <p className="text-exif text-muted-foreground">Dorsal</p>
                    <h1 className="font-display text-6xl leading-none font-extrabold font-stretch-semi-expanded">
                        <NumberRoll value={bib} label={`Dorsal ${bib}`} />
                    </h1>
                    {photos.length > 0 && (
                        <p className="text-lg" aria-live="polite">
                            Encontramos{' '}
                            <NumberRoll
                                value={photos.length}
                                rollOnMount
                                className="text-xl"
                            />{' '}
                            {photos.length === 1 ? 'foto' : 'fotos'} con tu
                            dorsal.
                        </p>
                    )}
                </header>

                {photos.length === 0 ? (
                    <div className="mt-8 max-w-md">
                        <p className="text-foreground/85">
                            Todavía no hay fotos con el dorsal {bib}. Los
                            fotógrafos pueden seguir subiendo fotos; revisa el
                            número o vuelve más tarde.
                        </p>
                        <BibSearch
                            className="mt-6"
                            action={styleguide.results.url(event.slug)}
                            range={event.bibRange}
                            suggestions={demoBibs}
                        />
                    </div>
                ) : (
                    <>
                        {/* Oferta del paquete arriba (especificación §4.3). */}
                        <section className="mt-6 rounded-lg border border-foreground/25 bg-card p-4">
                            <p className="font-medium">
                                Todas tus fotos por{' '}
                                <span className="text-figure">
                                    {formatFigure(event.packagePrice, 'cop')}
                                </span>
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {photos.length} fotos sueltas costarían{' '}
                                <span className="text-figure">
                                    {formatFigure(separately, 'cop')}
                                </span>
                                {savings > 0 && (
                                    <>
                                        : ahorras{' '}
                                        <span className="text-figure text-foreground">
                                            {formatFigure(savings, 'cop')}
                                        </span>
                                    </>
                                )}
                                . Incluye las fotos que se agreguen después.
                            </p>
                        </section>

                        <ul className="mt-6 grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 lg:grid-cols-4">
                            {photos.map((photo, index) => {
                                const state = cartState(photo);

                                return (
                                    <li
                                        key={photo.id}
                                        // Entrada en CSS: los resultados son contenido
                                        // crítico y no deben esperar a JavaScript.
                                        className={
                                            shouldAnimateItem(index)
                                                ? 'animate-page-in motion-reduce:animate-fade-in'
                                                : undefined
                                        }
                                        style={{
                                            animationDelay: `${staggerDelay(index)}s`,
                                        }}
                                    >
                                        <FocusBrackets
                                            active={arrived}
                                            size={14}
                                            delay={0.2 + staggerDelay(index)}
                                        >
                                            <button
                                                type="button"
                                                data-photo-id={photo.id}
                                                onClick={() => setOpen(index)}
                                                className="block w-full overflow-hidden rounded-sm bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                                aria-label={`Ver foto ${index + 1} de ${photos.length} en grande`}
                                            >
                                                <ResponsiveImage
                                                    picture={photo.image}
                                                    sizes="(min-width: 1024px) 25vw, (min-width: 640px) 33vw, 50vw"

                                                    priority={index < 2}
                                                    className="aspect-[2/3] w-full object-cover"
                                                />
                                            </button>
                                        </FocusBrackets>
                                        <p className="mt-2 text-exif text-muted-foreground">
                                            {formatCameraTime(
                                                photo.exif.takenAt,
                                            )}
                                        </p>
                                        {state === 'available' ? (
                                            <Button
                                                variant="outline"
                                                className="mt-2 h-11 w-full bg-transparent"
                                                onClick={() => addPhoto(photo)}
                                            >
                                                Agregar ·{' '}
                                                <span className="text-figure">
                                                    {formatFigure(
                                                        event.photoPrice,
                                                        'cop',
                                                    )}
                                                </span>
                                            </Button>
                                        ) : (
                                            <p className="mt-2 flex h-11 items-center justify-center gap-1.5 text-sm text-muted-foreground">
                                                <Check
                                                    aria-hidden
                                                    className="size-4 text-success-foreground"
                                                />
                                                {state === 'in-cart'
                                                    ? 'En tu carrito'
                                                    : 'En tu paquete'}
                                            </p>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </>
                )}
            </div>

            {photos.length > 0 && (
                // Barra del paquete: siempre al alcance del pulgar.
                <div className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-background pb-[env(safe-area-inset-bottom)]">
                    <AnimatePresence>
                        {confirmation && (
                            <m.p
                                key={confirmation}
                                role="status"
                                className="absolute -top-12 left-1/2 flex h-9 -translate-x-1/2 items-center gap-2 rounded-full border border-border bg-card px-4 text-sm whitespace-nowrap"
                                initial={{ opacity: 0, y: 6 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0 }}
                                transition={adaptTransition(
                                    reduced,
                                    transition.fade,
                                )}
                            >
                                <CircleCheck
                                    aria-hidden
                                    className="size-4 text-success-foreground"
                                />
                                {confirmation}
                            </m.p>
                        )}
                    </AnimatePresence>
                    <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-10">
                        <div className="min-w-0">
                            <p className="truncate text-sm font-medium">
                                Paquete · {photos.length} fotos
                            </p>
                            <p className="text-figure text-lg leading-tight">
                                {formatFigure(event.packagePrice, 'cop')}
                            </p>
                        </div>
                        {packageInCart ? (
                            <Button
                                variant="outline"
                                size="lg"
                                className="h-12 min-w-40 bg-transparent px-5"
                                onClick={() => cart.setOpen(true)}
                            >
                                <Check className="text-success-foreground" />
                                Ver carrito
                            </Button>
                        ) : (
                            <Button
                                size="lg"
                                className="h-12 min-w-40 px-5 text-base"
                                onClick={addPackage}
                            >
                                Agregar paquete
                            </Button>
                        )}
                    </div>
                </div>
            )}

            <PhotoViewer
                photos={photos}
                index={open}
                onIndexChange={setOpen}
                onClose={() => setOpen(null)}
                price={event.photoPrice}
                cartState={cartState}
                onAdd={addPhoto}
            />
        </LazyMotion>
    );
}
