import { Head, Link, router, usePage } from '@inertiajs/react';
import { LazyMotion, domMax } from 'motion/react';
import { ArrowLeft, ArrowRight, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import EventPageController from '@/actions/App/Http/Controllers/PublicEvents/EventPageController';
import SelfieSearchController from '@/actions/App/Http/Controllers/PublicEvents/SelfieSearchController';
import { NumberRoll } from '@/components/motion/number-roll';
import { FaceCrop } from '@/components/photo/face-crop';
import type { FaceBox } from '@/components/photo/face-crop';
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
import { Button } from '@/components/ui/button';
import { formatBib } from '@/lib/bib';
import { formatCameraTime, formatDeadline } from '@/lib/format';
import events from '@/routes/events';
import type { EventPhoto, PublicEvent } from '@/types/media';

/**
 * Una cara del dorsal (App\Actions\PublicEvents\GetBibFaces): su recorte de
 * la vista previa con marca de agua y en cuántas fotos sale. Lleva el id de
 * la cara, nunca el de la persona.
 */
type BibFace = {
    face: number;
    photoCount: number;
    crop: { src: string; width: number; height: number; bbox: FaceBox };
};

type ResultsProps = {
    event: PublicEvent;
    /** Dorsal normalizado: sin ceros a la izquierda. */
    bib: string;
    /** «¿Cuál eres tú?» (1.36): las caras del dorsal, mientras no elige una. */
    faces: BibFace[];
    /** La cara que eligió: sus fotos son las de `photos`. */
    chosen: BibFace | null;
    /** El paquete: de su persona si eligió cara; del dorsal si no tiene caras. */
    package: PackageOwner | null;
    /** Las fotos del paquete. */
    photos: EventPhoto[];
    /** Las demás con su dorsal, donde no sale su cara: se venden sueltas. */
    otherPhotos: EventPhoto[];
};

/**
 * Resultados de la búsqueda por dorsal (EventPageController@results). La
 * cara manda y el dorsal solo busca (§4.3, 1.36): si el dorsal tiene caras,
 * primero «¿Cuál eres tú?» y después sus fotos, con la oferta del paquete
 * arriba. Sin caras, las fotos con el dorsal confirmado, como antes.
 */
export default function Results(props: ResultsProps) {
    const { event, bib, faces } = props;
    // Como se imprime en el evento («005», 1.34); el carrito guarda `bib`.
    const shownBib = formatBib(bib, event.bibDigits);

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
                </header>

                {faces.length > 0 ? (
                    <FaceChooser
                        event={event}
                        bib={bib}
                        shownBib={shownBib}
                        faces={faces}
                    />
                ) : (
                    <BibPhotos {...props} shownBib={shownBib} />
                )}
            </div>
        </LazyMotion>
    );
}

/**
 * «¿Cuál eres tú?» (1.36): con una sola cara, «¿Eres tú?». Elegir solo
 * cambia lo que compra esta sesión, nunca el dorsal de nadie. Quien no se
 * ve en ninguna se busca con un selfie.
 */
function FaceChooser({
    event,
    bib,
    shownBib,
    faces,
}: {
    event: PublicEvent;
    bib: string;
    shownBib: string;
    faces: BibFace[];
}) {
    const [choosing, setChoosing] = useState<number | null>(null);
    const error = (usePage().props.errors as Record<string, string>).face;
    const single = faces.length === 1 ? faces[0] : null;

    const choose = (face: number) =>
        router.post(
            EventPageController.chooseFace.url(event.slug),
            { dorsal: bib, face },
            {
                onStart: () => setChoosing(face),
                onFinish: () => setChoosing(null),
            },
        );

    return (
        <section
            aria-labelledby="who-are-you"
            className="mt-8 flex max-w-3xl flex-col gap-6"
        >
            <div className="flex flex-col gap-2">
                <h2
                    id="who-are-you"
                    className="font-display text-3xl font-bold font-stretch-semi-expanded"
                >
                    {single ? '¿Eres tú?' : '¿Cuál eres tú?'}
                </h2>
                <p className="max-w-xl text-foreground/85">
                    {single ? (
                        <>
                            Sale en{' '}
                            <span className="text-figure">
                                {single.photoCount}
                            </span>{' '}
                            {single.photoCount === 1 ? 'foto' : 'fotos'} con el{' '}
                            <span className="text-figure">{shownBib}</span>.
                        </>
                    ) : (
                        <>
                            En las fotos, el{' '}
                            <span className="text-figure">{shownBib}</span> sale
                            con{' '}
                            <span className="text-figure">{faces.length}</span>{' '}
                            personas. Toca tu cara y te mostramos tus fotos.
                        </>
                    )}
                </p>
            </div>

            {error && (
                <p role="alert" className="text-sm text-destructive-foreground">
                    {error}
                </p>
            )}

            {single ? (
                <div className="flex flex-col items-center gap-5 sm:flex-row sm:items-end">
                    <FaceCrop
                        square
                        src={single.crop.src}
                        bbox={single.crop.bbox}
                        width={single.crop.width}
                        height={single.crop.height}
                        className="w-48 rounded-sm sm:w-56"
                    />
                    <Button
                        size="lg"
                        className="h-12 w-full text-base sm:w-auto sm:min-w-48"
                        disabled={choosing !== null}
                        onClick={() => choose(single.face)}
                    >
                        {choosing !== null && (
                            <LoaderCircle className="animate-spin" />
                        )}
                        Sí, soy yo
                    </Button>
                </div>
            ) : (
                <ul className="grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                    {faces.map((face) => (
                        <li key={face.face}>
                            <button
                                type="button"
                                disabled={choosing !== null}
                                onClick={() => choose(face.face)}
                                aria-label={`Soy esta persona, sale en ${face.photoCount} ${face.photoCount === 1 ? 'foto' : 'fotos'}`}
                                className="group flex w-full flex-col gap-1.5 rounded-sm text-left focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-60"
                            >
                                <span className="relative block">
                                    <FaceCrop
                                        square
                                        src={face.crop.src}
                                        bbox={face.crop.bbox}
                                        width={face.crop.width}
                                        height={face.crop.height}
                                        className="w-full rounded-sm ring-1 ring-border transition-shadow duration-(--motion-instant) group-hover:ring-2 group-hover:ring-foreground"
                                    />
                                    {choosing === face.face && (
                                        <span className="absolute inset-0 flex items-center justify-center bg-background/60">
                                            <LoaderCircle className="size-5 animate-spin" />
                                        </span>
                                    )}
                                </span>
                                <span className="text-center text-figure text-xs text-muted-foreground">
                                    {face.photoCount}{' '}
                                    {face.photoCount === 1 ? 'foto' : 'fotos'}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <p className="max-w-xl text-sm text-muted-foreground">
                Tu paquete trae las fotos donde sale tu cara, y las de espalda o
                de lejos donde se lee tu número.
            </p>

            {event.selfieSearch && (
                <div className="flex max-w-md flex-col gap-3 border-t border-border pt-6">
                    <p className="font-medium">
                        {single
                            ? '¿No eres tú?'
                            : '¿No eres ninguna de estas personas?'}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Puede que tu número no se haya leído bien. Con un selfie
                        te encontramos por tu cara.
                    </p>
                    <SelfieSearch
                        action={SelfieSearchController.store.url(event.slug)}
                    />
                </div>
            )}
        </section>
    );
}

/**
 * Las fotos y el paquete: los de la cara que eligió (1.36) o, en un dorsal
 * sin caras, los del dorsal.
 */
function BibPhotos({
    event,
    bib,
    shownBib,
    chosen,
    package: owner,
    photos,
    otherPhotos,
}: ResultsProps & { shownBib: string }) {
    const cart = useCart();
    const [confirmation, confirm] = useCartToast();
    const [leaving, setLeaving] = useState(false);

    const presale = event.presaleOpen;
    // El paquete solo se vende a quien ya tiene fotos, también en preventa
    // (§3.3). Antes de abrir las ventas, solo en preventa (1.33).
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
    // Patrocinado (1.28): el paquete se descarga gratis.
    const freePackage =
        event.sponsored &&
        !event.salesEnded &&
        owner !== null &&
        photos.length > 0;
    const packageInCart = owner !== null && cart.hasPackage(event.slug, owner);
    const includes = chosen
        ? 'con tu cara, o con tu dorsal de espalda o de lejos,'
        : 'con tu dorsal';

    const notMe = () =>
        router.delete(EventPageController.forgetFace.url(event.slug), {
            data: { dorsal: bib },
            onStart: () => setLeaving(true),
            onFinish: () => setLeaving(false),
        });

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

    const added = (replaced: boolean, what: string) =>
        confirm(
            replaced ? 'Empezamos un carrito nuevo para este evento' : what,
        );

    const addPhoto = (covered: boolean) => (photo: EventPhoto) => {
        const time = formatCameraTime(photo.exif.takenAt);

        added(
            cart.add({
                id: `photo-${photo.id}`,
                kind: 'photo',
                photo: photo.id,
                label: `Foto · dorsal ${shownBib}${time ? ` · ${time}` : ''}`,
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
                id:
                    owner.person !== null
                        ? `package-${event.slug}-person-${owner.person}`
                        : `package-${event.slug}-${bib}`,
                kind: 'package',
                label: `Paquete · dorsal ${shownBib}${presale ? ' · preventa' : ''}`,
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
        <>
            {chosen && (
                <div className="mt-6 flex max-w-2xl items-center gap-3">
                    <FaceCrop
                        square
                        src={chosen.crop.src}
                        bbox={chosen.crop.bbox}
                        width={chosen.crop.width}
                        height={chosen.crop.height}
                        className="w-12 rounded-sm"
                    />
                    <p className="min-w-0 flex-1 font-display text-2xl font-bold font-stretch-semi-expanded">
                        Tus fotos
                    </p>
                    <Button
                        variant="ghost"
                        className="h-11"
                        disabled={leaving}
                        onClick={notMe}
                    >
                        No soy yo
                    </Button>
                </div>
            )}

            {photos.length > 0 && (
                <p className="mt-3 text-lg" aria-live="polite">
                    Encontramos{' '}
                    <NumberRoll
                        value={photos.length}
                        rollOnMount
                        className="text-xl"
                    />{' '}
                    {photos.length === 1 ? 'foto' : 'fotos'}{' '}
                    {chosen ? 'tuyas' : 'con tu dorsal'}.
                </p>
            )}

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
                    includes={includes}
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
                    includes={includes}
                />
            )}

            {photos.length > 0 ? (
                <PhotoGrid
                    className="mt-6"
                    photos={photos}
                    price={event.photoPrice}
                    cartState={cartState(true)}
                    onAdd={addPhoto(true)}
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

            {otherPhotos.length > 0 && (
                <section className="mt-12">
                    <header className="mb-6 flex max-w-2xl flex-col gap-1">
                        <h2 className="font-display text-xl font-bold font-stretch-semi-expanded">
                            Más fotos donde podrías salir
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Tienen el{' '}
                            <span className="text-figure">{shownBib}</span>,
                            pero no reconocemos tu cara.{' '}
                            {event.sponsored
                                ? 'No entran en tus fotos gratis.'
                                : 'No van en el paquete: si sales, cómprala suelta.'}
                        </p>
                    </header>
                    <PhotoGrid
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
                    ¿Faltan fotos tuyas? Revisa las fotos sin identificar
                    <ArrowRight aria-hidden className="size-4 shrink-0" />
                </Link>
            )}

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
                // Sin la barra del paquete, el aviso de lo agregado va solo.
                <CartToast
                    message={confirmation}
                    className="fixed bottom-[max(1.5rem,env(safe-area-inset-bottom))] left-1/2 z-30 -translate-x-1/2"
                />
            )}
        </>
    );
}
