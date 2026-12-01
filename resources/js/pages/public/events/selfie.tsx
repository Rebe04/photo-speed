import { Head, Link } from '@inertiajs/react';
import { LazyMotion, domMax } from 'motion/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import SelfieSearchController from '@/actions/App/Http/Controllers/PublicEvents/SelfieSearchController';
import { NumberRoll } from '@/components/motion/number-roll';
import { BibSearch } from '@/components/public/bib-search';
import { BibSearchToggle } from '@/components/public/bib-search-toggle';
import { useCart } from '@/components/public/cart';
import type { PackageOwner } from '@/components/public/cart';
import { CartToast, useCartToast } from '@/components/public/cart-toast';
import {
    PackageBar,
    PackageMinimumNote,
    PackageOffer,
} from '@/components/public/package-offer';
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

type SelfieResultsProps = {
    event: PublicEvent;
    /**
     * Paquete de su persona (§3.3, 1.36): sus fotos y las de su dorsal, si
     * la cara le dio uno, leído sin cara. null si el selfie no encontró a
     * ninguna persona.
     */
    package: PackageOwner | null;
    /** Las fotos que cubre el paquete. */
    photos: EventPhoto[];
    /** Las que se parecen al selfie y el paquete no cubre: se venden sueltas. */
    otherPhotos: EventPhoto[];
};

/**
 * Resultados de la búsqueda por selfie (SelfieSearchController@show): las
 * fotos de su persona, también las que no tienen su dorsal legible, con la
 * oferta del paquete arriba (§4.3, §5.1).
 */
export default function SelfieResults({
    event,
    package: owner,
    photos,
    otherPhotos,
}: SelfieResultsProps) {
    const cart = useCart();
    const [confirmation, confirm] = useCartToast();

    const presale = event.presaleOpen;
    const total = photos.length + otherPhotos.length;
    // Antes de abrir las ventas, solo el paquete en preventa (1.33).
    const sellsPackage =
        !event.sponsored &&
        !event.salesEnded &&
        (event.salesOpen || event.presaleOpen) &&
        owner !== null &&
        photos.length > 0;
    // Con menos fotos que el mínimo el servidor no ofrece el paquete (1.40):
    // se compran sueltas.
    const belowMinimum =
        !event.sponsored &&
        !event.salesEnded &&
        event.salesOpen &&
        owner === null &&
        photos.length > 0 &&
        photos.length < event.packageMinPhotos;
    // Patrocinado (1.28): el paquete de su persona se descarga gratis.
    const freePackage =
        event.sponsored &&
        !event.salesEnded &&
        owner !== null &&
        photos.length > 0;
    const packageInCart = owner !== null && cart.hasPackage(event.slug, owner);
    // Como se imprime en el evento («005», 1.34); el carrito guarda `bib`.
    const shownBib = owner?.bib ? formatBib(owner.bib, event.bibDigits) : null;
    const packageId = `package-${event.slug}-person-${owner?.person}`;

    const added = (replaced: boolean, what: string) =>
        confirm(
            replaced ? 'Empezamos un carrito nuevo para este evento' : what,
        );

    const cartState =
        (covered: boolean) =>
        (photo: EventPhoto): PhotoCartState => {
            if (event.salesEnded) {
                return 'sales-ended';
            }

            if (event.sponsored) {
                return 'free';
            }

            if (covered && packageInCart) {
                return 'in-package';
            }

            if (!event.salesOpen) {
                return 'presale-only';
            }

            return cart.has(`photo-${photo.id}`) ? 'in-cart' : 'available';
        };

    const addPhoto = (covered: boolean) => (photo: EventPhoto) => {
        const time = formatCameraTime(photo.exif.takenAt);

        added(
            cart.add({
                id: `photo-${photo.id}`,
                kind: 'photo',
                photo: photo.id,
                label: `Foto${covered && owner?.bib ? ` · dorsal ${shownBib}` : ''}${time ? ` · ${time}` : ''}`,
                price: event.photoPrice,
                event: event.slug,
                // Una foto que el paquete cubre sale del carrito al agregarlo.
                ...(covered && owner?.bib ? { bib: owner.bib } : {}),
                ...(covered && owner?.person ? { person: owner.person } : {}),
                thumb: photo.image,
            }),
            'Foto agregada al carrito',
        );
    };

    const addPackage = () => {
        if (!owner) {
            return;
        }

        added(
            cart.add({
                id: packageId,
                kind: 'package',
                label: `Paquete · tus fotos${owner.bib ? ` · dorsal ${shownBib}` : ' por selfie'}${presale ? ' · preventa' : ''}`,
                price: event.packagePrice,
                event: event.slug,
                ...(owner.bib !== null ? { bib: owner.bib } : {}),
                ...(owner.person !== null ? { person: owner.person } : {}),
                photoIds: photos.map((photo) => photo.id),
                thumb: photos[0]?.image,
            }),
            'Paquete agregado al carrito',
        );
    };

    return (
        // El arrastre del visor necesita domMax, como en los resultados por dorsal.
        <LazyMotion features={domMax}>
            <Head title={`Tus fotos · ${event.name}`} />

            <div className="mx-auto max-w-7xl px-4 pt-6 pb-40 sm:px-6 lg:px-10 lg:pt-10">
                <Link
                    href={events.show(event.slug)}
                    className="inline-flex h-11 items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft aria-hidden className="size-4" />
                    {event.name}
                </Link>

                <header className="mt-2 flex flex-col gap-2">
                    <p className="text-exif text-muted-foreground">
                        Búsqueda por selfie
                    </p>
                    <h1 className="font-display text-5xl leading-none font-extrabold uppercase font-stretch-semi-expanded">
                        Tus fotos
                    </h1>
                    {photos.length > 0 && (
                        <p className="text-lg" aria-live="polite">
                            Encontramos{' '}
                            <NumberRoll
                                value={photos.length}
                                rollOnMount
                                className="text-xl"
                            />{' '}
                            {photos.length === 1 ? 'foto' : 'fotos'} donde sales
                            {owner?.bib && (
                                <>
                                    , con el dorsal{' '}
                                    <NumberRoll
                                        value={shownBib ?? owner.bib}
                                        className="text-xl"
                                    />
                                </>
                            )}
                            .
                        </p>
                    )}
                    {photos.length === 0 && otherPhotos.length > 0 && (
                        <p className="text-lg" aria-live="polite">
                            Encontramos{' '}
                            <NumberRoll
                                value={otherPhotos.length}
                                rollOnMount
                                className="text-xl"
                            />{' '}
                            {otherPhotos.length === 1 ? 'foto' : 'fotos'} donde
                            podrías salir.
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

                {total === 0 && (
                    <div className="mt-6 flex max-w-md flex-col gap-6">
                        <p className="text-foreground/85">
                            No te encontramos en las fotos de este evento.
                            Prueba con otra foto donde se vea bien tu cara
                            {event.usesBibs ? ', o busca tu dorsal.' : '.'}
                        </p>
                        {event.selfieSearch && (
                            <SelfieSearch
                                primary
                                action={SelfieSearchController.store.url(
                                    event.slug,
                                )}
                            />
                        )}
                        {/* El dorsal, detrás de un botón secundario. */}
                        {event.usesBibs &&
                            (event.selfieSearch ? (
                                <BibSearchToggle
                                    action={events.results.url(event.slug)}
                                    range={event.bibRange}
                                    bibDigits={event.bibDigits}
                                />
                            ) : (
                                <BibSearch
                                    action={events.results.url(event.slug)}
                                    range={event.bibRange}
                                    bibDigits={event.bibDigits}
                                />
                            ))}
                    </div>
                )}

                {sellsPackage && (
                    <PackageOffer
                        className="mt-6"
                        event={event}
                        photoCount={photos.length}
                        includes={
                            owner?.bib
                                ? 'con tu cara, o con tu dorsal de espalda o de lejos,'
                                : 'donde sale tu cara'
                        }
                    />
                )}

                {belowMinimum && (
                    <PackageMinimumNote
                        className="mt-6"
                        minimum={event.packageMinPhotos}
                    />
                )}

                {freePackage && (
                    <SponsoredOffer
                        className="mt-6"
                        photoCount={photos.length}
                        includes={
                            owner?.bib
                                ? 'con tu cara, o con tu dorsal de espalda o de lejos,'
                                : 'donde sale tu cara'
                        }
                    />
                )}

                {photos.length > 0 && (
                    <PhotoGrid
                        className="mt-6"
                        photos={photos}
                        price={event.photoPrice}
                        cartState={cartState(true)}
                        onAdd={addPhoto(true)}
                    />
                )}

                {otherPhotos.length > 0 && (
                    <section className="mt-12">
                        {photos.length > 0 && (
                            <header className="mb-6 flex max-w-2xl flex-col gap-1">
                                <h2 className="font-display text-xl font-bold font-stretch-semi-expanded">
                                    Más fotos donde podrías salir
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {event.sponsored
                                        ? 'No entran en tus fotos gratis.'
                                        : 'No entran en tu paquete. Si sales en alguna, se compra suelta.'}
                                </p>
                            </header>
                        )}
                        <PhotoGrid
                            className={photos.length === 0 ? 'mt-6' : undefined}
                            photos={otherPhotos}
                            price={event.photoPrice}
                            cartState={cartState(false)}
                            onAdd={addPhoto(false)}
                        />
                    </section>
                )}

                {event.unidentifiedCount > 0 && (
                    <Link
                        href={events.unidentified(event.slug)}
                        className="mt-8 inline-flex min-h-11 items-center gap-2 text-sm text-foreground/85 hover:text-foreground"
                    >
                        {event.usesBibs
                            ? '¿Faltan fotos tuyas? Revisa las fotos sin identificar'
                            : '¿Faltan fotos tuyas? Revisa todas las fotos del evento'}
                        <ArrowRight aria-hidden className="size-4 shrink-0" />
                    </Link>
                )}
            </div>

            {freePackage && owner !== null && (
                <FreeDownloadBar
                    eventSlug={event.slug}
                    owner={owner}
                    photoCount={photos.length}
                />
            )}

            {sellsPackage ? (
                <PackageBar
                    event={event}
                    photoCount={photos.length}
                    inCart={packageInCart}
                    confirmation={confirmation}
                    onAdd={addPackage}
                    onOpenCart={() => cart.setOpen(true)}
                />
            ) : (
                <CartToast
                    message={confirmation}
                    className="fixed bottom-[max(1.5rem,env(safe-area-inset-bottom))] left-1/2 z-30 -translate-x-1/2"
                />
            )}
        </LazyMotion>
    );
}
