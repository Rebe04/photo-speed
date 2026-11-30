import { Head, Link } from '@inertiajs/react';
import { LazyMotion, domMax } from 'motion/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import SelfieSearchController from '@/actions/App/Http/Controllers/PublicEvents/SelfieSearchController';
import { NumberRoll } from '@/components/motion/number-roll';
import { BibSearch } from '@/components/public/bib-search';
import { BibSearchToggle } from '@/components/public/bib-search-toggle';
import { useCart } from '@/components/public/cart';
import { useCartToast } from '@/components/public/cart-toast';
import { PackageBar, PackageOffer } from '@/components/public/package-offer';
import { PhotoGrid } from '@/components/public/photo-grid';
import type { PhotoCartState } from '@/components/public/photo-viewer';
import { SelfieSearch } from '@/components/public/selfie-search';
import {
    FreeDownloadBar,
    SponsoredOffer,
} from '@/components/public/sponsored-offer';
import { formatBib } from '@/lib/bib';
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
    // Como se imprime en el evento («005», 1.34); el carrito guarda `bib`.
    const shownBib = formatBib(bib, event.bibDigits);
    const [confirmation, confirm] = useCartToast();

    const presale = event.presaleOpen;
    // El paquete solo se vende a quien ya tiene fotos, también en preventa
    // (§3.3). Antes de abrir las ventas, solo en preventa (1.33).
    const sellsPackage =
        !event.sponsored &&
        !event.salesEnded &&
        (event.salesOpen || event.presaleOpen) &&
        photos.length > 0;
    // Patrocinado (1.28): el paquete del dorsal se descarga gratis.
    const freePackage =
        event.sponsored && !event.salesEnded && photos.length > 0;
    const packageInCart = cart.hasPackage(event.slug, { bib, person: null });

    const cartState = (photo: EventPhoto): PhotoCartState => {
        if (event.salesEnded) {
            return 'sales-ended';
        }

        if (event.sponsored) {
            return 'free';
        }

        if (packageInCart) {
            return 'in-package';
        }

        if (!event.salesOpen) {
            return 'presale-only';
        }

        return cart.has(`photo-${photo.id}`) ? 'in-cart' : 'available';
    };

    const addPhoto = (photo: EventPhoto) => {
        const time = formatCameraTime(photo.exif.takenAt);

        const replaced = cart.add({
            id: `photo-${photo.id}`,
            kind: 'photo',
            photo: photo.id,
            label: `Foto · dorsal ${shownBib}${time ? ` · ${time}` : ''}`,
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
            label: `Paquete · dorsal ${shownBib}${presale ? ' · preventa' : ''}`,
            price: event.packagePrice,
            event: event.slug,
            bib,
            photoIds: photos.map((photo) => photo.id),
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
            <Head title={`Dorsal ${shownBib} · ${event.name}`} />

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
                        <NumberRoll
                            value={shownBib}
                            label={`Dorsal ${shownBib}`}
                        />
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
                            ? `No hay fotos con el dorsal ${shownBib}. Revisa el número.`
                            : `Todavía no hay fotos con el dorsal ${shownBib}. Los fotógrafos pueden seguir subiendo fotos; revisa el número o vuelve más tarde.`}
                    </p>
                )}

                {sellsPackage && (
                    <PackageOffer
                        className="mt-6"
                        event={event}
                        photoCount={photos.length}
                        includes="con tu dorsal"
                    />
                )}

                {freePackage && (
                    <SponsoredOffer
                        className="mt-6"
                        photoCount={photos.length}
                        includes="con tu dorsal"
                    />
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
                    <div className="mt-8 flex max-w-md flex-col gap-4">
                        {/* Sin fotos con su dorsal, su cara puede encontrarlas (§3.3):
                            el selfie va primero y otro dorsal queda detrás de un botón. */}
                        {event.selfieSearch ? (
                            <>
                                <p className="text-sm text-muted-foreground">
                                    ¿Tu dorsal no se leyó? Búscate por tu cara.
                                </p>
                                <SelfieSearch
                                    primary
                                    action={SelfieSearchController.store.url(
                                        event.slug,
                                    )}
                                />
                                <BibSearchToggle
                                    label="Buscar otro dorsal"
                                    action={events.results.url(event.slug)}
                                    range={event.bibRange}
                                    bibDigits={event.bibDigits}
                                />
                            </>
                        ) : (
                            <BibSearch
                                action={events.results.url(event.slug)}
                                range={event.bibRange}
                                bibDigits={event.bibDigits}
                            />
                        )}
                    </div>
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

            {freePackage && (
                <FreeDownloadBar
                    eventSlug={event.slug}
                    owner={{ bib, person: null }}
                    photoCount={photos.length}
                />
            )}

            {sellsPackage && (
                <PackageBar
                    event={event}
                    photoCount={photos.length}
                    inCart={packageInCart}
                    confirmation={confirmation}
                    onAdd={addPackage}
                    onOpenCart={() => cart.setOpen(true)}
                />
            )}
        </LazyMotion>
    );
}
