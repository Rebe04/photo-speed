import { Head, Link } from '@inertiajs/react';
import { LazyMotion, domMax } from 'motion/react';
import { ArrowLeft, Images } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useCart } from '@/components/public/cart';
import { CartToast, useCartToast } from '@/components/public/cart-toast';
import { PhotoGrid } from '@/components/public/photo-grid';
import type { PhotoCartState } from '@/components/public/photo-viewer';
import { Button } from '@/components/ui/button';
import { formatCameraTime, formatDeadline } from '@/lib/format';
import events from '@/routes/events';
import type { EventPhoto, Pagination, PublicEvent } from '@/types/media';

type UnidentifiedProps = {
    event: PublicEvent;
    photos: EventPhoto[];
    pagination: Pagination;
};

/**
 * Fotos no identificadas del evento (EventPageController@unidentified, §4.3):
 * las que no tienen ningún dorsal confirmado. El competidor revisa si sale
 * en alguna y la compra suelta. En un evento sin dorsales (1.23) son todas
 * las fotos del evento.
 */
export default function Unidentified({
    event,
    photos,
    pagination,
}: UnidentifiedProps) {
    const cart = useCart();
    const [confirmation, confirm] = useCartToast();
    const title = event.usesBibs
        ? 'Fotos sin identificar'
        : 'Todas las fotos del evento';

    const cartState = (photo: EventPhoto): PhotoCartState => {
        if (event.salesEnded) {
            return 'sales-ended';
        }

        // Patrocinado (1.28): no hay fotos sueltas, van gratis con las suyas.
        if (event.sponsored) {
            return 'free';
        }

        // Antes de abrir las ventas no hay sueltas (1.33).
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
            label: `${event.usesBibs ? 'Foto sin identificar' : 'Foto'}${time ? ` · ${time}` : ''}`,
            price: event.photoPrice,
            event: event.slug,
            thumb: photo.image,
        });
        confirm(
            replaced
                ? 'Empezamos un carrito nuevo para este evento'
                : 'Foto agregada al carrito',
        );
    };

    return (
        // El arrastre del visor necesita domMax (ver results.tsx).
        <LazyMotion features={domMax}>
            <Head title={`${title} · ${event.name}`} />

            <div className="mx-auto max-w-7xl px-4 pt-6 pb-24 sm:px-6 lg:px-10 lg:pt-10">
                <Link
                    href={events.show(event.slug)}
                    className="inline-flex h-11 items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft aria-hidden className="size-4" />
                    {event.name}
                </Link>

                <header className="mt-2 flex max-w-2xl flex-col gap-2">
                    <h1 className="font-display text-4xl leading-none font-extrabold uppercase font-stretch-semi-expanded sm:text-5xl">
                        {title}
                    </h1>
                    <p className="text-foreground/85">
                        {event.usesBibs
                            ? 'Fotos en las que todavía no identificamos ningún dorsal: de lado, tapado por el brazo o de espaldas. Revisa si sales en alguna.'
                            : 'Todas las fotos de este evento, en el orden en que se tomaron. Revisa si sales en alguna, o búscate con un selfie en la página del evento.'}
                    </p>
                    {event.sponsored && !event.salesEnded && (
                        <p className="text-sm text-muted-foreground">
                            Las fotos de este evento son gratis, cortesía del
                            organizador:{' '}
                            {event.usesBibs
                                ? 'búscate por tu dorsal o con un selfie'
                                : 'búscate con un selfie'}{' '}
                            en la página del evento para descargar las tuyas.
                        </p>
                    )}
                    {event.salesEnded && (
                        <p className="text-sm text-muted-foreground">
                            Las ventas de este evento cerraron
                            {event.salesEndAt &&
                                ` el ${formatDeadline(event.salesEndAt)}`}
                            . Todavía puedes ver las fotos.
                        </p>
                    )}
                </header>

                {photos.length === 0 ? (
                    <EmptyState
                        icon={Images}
                        title={
                            event.usesBibs
                                ? 'Todas las fotos tienen dorsal'
                                : 'Todavía no hay fotos'
                        }
                        description={
                            event.usesBibs
                                ? 'Busca tu número de dorsal en la página del evento para ver tus fotos.'
                                : 'Las fotos aparecen aquí a medida que los fotógrafos las suben.'
                        }
                        actions={
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 bg-transparent"
                            >
                                <Link href={events.show(event.slug)}>
                                    {event.usesBibs
                                        ? 'Buscar mi dorsal'
                                        : 'Volver al evento'}
                                </Link>
                            </Button>
                        }
                        className="mt-8"
                    />
                ) : (
                    <PhotoGrid
                        // Al cambiar de página, la grilla vuelve a entrar.
                        key={pagination.currentPage}
                        className="mt-8"
                        photos={photos}
                        price={event.photoPrice}
                        cartState={cartState}
                        onAdd={addPhoto}
                    />
                )}

                {pagination.lastPage > 1 && (
                    <nav
                        aria-label="Páginas"
                        className="mt-10 flex flex-wrap items-center justify-between gap-3"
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
            </div>

            <CartToast
                message={confirmation}
                className="fixed bottom-[max(1.5rem,env(safe-area-inset-bottom))] left-1/2 z-30 -translate-x-1/2"
            />
        </LazyMotion>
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
