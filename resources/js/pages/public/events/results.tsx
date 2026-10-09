import { Head, Link } from '@inertiajs/react';
import { LazyMotion, domMax } from 'motion/react';
import { ArrowLeft, ArrowRight, Check } from 'lucide-react';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { BibSearch } from '@/components/public/bib-search';
import { useCart } from '@/components/public/cart';
import { CartToast, useCartToast } from '@/components/public/cart-toast';
import { PackagePrice } from '@/components/public/package-price';
import { PhotoGrid } from '@/components/public/photo-grid';
import type { PhotoCartState } from '@/components/public/photo-viewer';
import { Button } from '@/components/ui/button';
import { formatCameraTime, formatDeadline } from '@/lib/format';
import events from '@/routes/events';
import type { EventPhoto, PublicEvent } from '@/types/media';

type ResultsProps = {
    event: PublicEvent;
    /** Dorsal normalizado: sin ceros a la izquierda. */
    bib: string;
    photos: EventPhoto[];
};

/**
 * Resultados de la búsqueda por dorsal (EventPageController@results): las
 * fotos con el dorsal confirmado y la oferta del paquete arriba (§4.3).
 */
export default function Results({ event, bib, photos }: ResultsProps) {
    const cart = useCart();
    const [confirmation, confirm] = useCartToast();

    const presale = event.presaleEndsAt !== null;
    // El paquete se vende con fotos o, en preventa, antes de que existan (§3.1).
    const sellsPackage = !event.salesEnded && (photos.length > 0 || presale);
    const packageInCart = cart.hasPackage(event.slug, bib);
    const separately = event.photoPrice * photos.length;
    const savings = Math.max(separately - event.packagePrice, 0);

    const cartState = (photo: EventPhoto): PhotoCartState => {
        if (event.salesEnded) {
            return 'sales-ended';
        }

        if (packageInCart) {
            return 'in-package';
        }

        return cart.has(`photo-${photo.id}`) ? 'in-cart' : 'available';
    };

    const addPhoto = (photo: EventPhoto) => {
        const time = formatCameraTime(photo.exif.takenAt);

        const replaced = cart.add({
            id: `photo-${photo.id}`,
            kind: 'photo',
            label: `Foto · dorsal ${bib}${time ? ` · ${time}` : ''}`,
            price: event.photoPrice,
            event: event.slug,
            bib,
            thumb: photo.image,
        });
        confirm(
            replaced
                ? 'Empezamos un carrito nuevo para este evento'
                : 'Foto agregada al carrito',
        );
    };

    const addPackage = () => {
        const replaced = cart.add({
            id: `package-${event.slug}-${bib}`,
            kind: 'package',
            label: `Paquete · dorsal ${bib}${presale ? ' · preventa' : ''}`,
            price: event.packagePrice,
            event: event.slug,
            bib,
            thumb: photos[0]?.image,
        });
        confirm(
            replaced
                ? 'Empezamos un carrito nuevo para este evento'
                : 'Paquete agregado al carrito',
        );
    };

    return (
        // El arrastre del visor necesita domMax. Se carga solo en esta página
        // (Inertia separa cada página en su propio chunk).
        <LazyMotion features={domMax}>
            <Head title={`Dorsal ${bib} · ${event.name}`} />

            <div className="mx-auto max-w-7xl px-4 pt-6 pb-40 sm:px-6 lg:px-10 lg:pt-10">
                <Link
                    href={events.show(event.slug)}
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

                {event.salesEnded && (
                    <p className="mt-6 max-w-md text-sm text-muted-foreground">
                        Las ventas de este evento cerraron
                        {event.salesEndAt &&
                            ` el ${formatDeadline(event.salesEndAt)}`}
                        . Todavía puedes ver las fotos.
                    </p>
                )}

                {photos.length === 0 && (
                    <p className="mt-6 max-w-md text-foreground/85">
                        {event.salesEnded
                            ? `No hay fotos con el dorsal ${bib}. Revisa el número.`
                            : `Todavía no hay fotos con el dorsal ${bib}. Los fotógrafos pueden seguir subiendo fotos; revisa el número o vuelve más tarde.`}
                    </p>
                )}

                {sellsPackage && (
                    // Oferta del paquete arriba (especificación §4.3).
                    <section className="mt-6 max-w-2xl rounded-lg border border-foreground/25 bg-card p-4">
                        <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                            <p className="font-medium">
                                {presale
                                    ? 'Todas tus fotos, en preventa'
                                    : 'Todas tus fotos'}
                            </p>
                            <PackagePrice event={event} align="start" />
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {photos.length > 0 && (
                                <>
                                    {photos.length}{' '}
                                    {photos.length === 1
                                        ? 'foto suelta costaría'
                                        : 'fotos sueltas costarían'}{' '}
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
                                    .{' '}
                                </>
                            )}
                            Incluye las fotos con tu dorsal que se agreguen
                            después.
                        </p>
                    </section>
                )}

                {photos.length > 0 ? (
                    <PhotoGrid
                        className="mt-6"
                        photos={photos}
                        price={event.photoPrice}
                        cartState={cartState}
                        onAdd={addPhoto}
                    />
                ) : (
                    <BibSearch
                        className="mt-8 max-w-md"
                        action={events.results.url(event.slug)}
                        range={event.bibRange}
                    />
                )}

                {event.unidentifiedCount > 0 && (
                    <Link
                        href={events.unidentified(event.slug)}
                        className="mt-8 inline-flex min-h-11 items-center gap-2 text-sm text-foreground/85 hover:text-foreground"
                    >
                        ¿Faltan fotos tuyas? Revisa las fotos sin identificar
                        <ArrowRight aria-hidden className="size-4 shrink-0" />
                    </Link>
                )}
            </div>

            {sellsPackage && (
                // Barra del paquete: siempre al alcance del pulgar.
                <div className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-background pb-[env(safe-area-inset-bottom)]">
                    <CartToast
                        message={confirmation}
                        className="absolute -top-12 left-1/2 -translate-x-1/2"
                    />
                    <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-10">
                        <div className="min-w-0">
                            <p className="truncate text-sm font-medium">
                                {presale ? 'Paquete en preventa' : 'Paquete'}
                                {photos.length > 0 &&
                                    ` · ${photos.length} ${photos.length === 1 ? 'foto' : 'fotos'}`}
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
        </LazyMotion>
    );
}
