import { Head, Link, router } from '@inertiajs/react';
import { Images } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { formatFigure } from '@/components/motion/number-roll';
import { PhotoLightbox } from '@/components/photo/photo-lightbox';
import { SoldPhotoCard } from '@/components/sales/sold-photo-card';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatShortDate } from '@/lib/format';
import { dashboard } from '@/routes';
import { index as photographerEvents } from '@/routes/photographer/events';
import { photos as soldPhotos } from '@/routes/photographer/sales';
import type { Pagination } from '@/types/media';
import type { SoldPhoto } from '@/types/sales';

type SoldPhotosProps = {
    /** Los eventos con ventas, el más reciente primero. */
    events: { id: number; name: string; date: string }[];
    /** Evento elegido; null para todos. */
    eventId: number | null;
    /** Fotos distintas vendidas y ventas en total (una foto en dos paquetes son dos). */
    totals: { photos: number; sales: number };
    photos: SoldPhoto[];
    pagination: Pagination;
};

const ALL = 'all';

/**
 * Galería de las fotos vendidas del fotógrafo (GetPhotographerSoldPhotos,
 * tarea 1.17): sueltas o en un paquete, con cuántas veces se vendió cada
 * una. No dice quién las compró (§12, decisión 22).
 */
export default function SoldPhotos({
    events,
    eventId,
    totals,
    photos,
    pagination,
}: SoldPhotosProps) {
    // En grande, con marca de agua: solo las que vendió (1.30).
    const [open, setOpen] = useState<number | null>(null);
    const views = photos.flatMap((photo) => (photo.view ? [photo.view] : []));

    const chooseEvent = (value: string) => {
        router.get(
            soldPhotos({ query: value === ALL ? {} : { event: value } }),
            {},
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Fotos vendidas" />

            <div className="flex flex-1 flex-col gap-6 p-4 lg:p-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                            Fotos vendidas
                        </h1>
                        {totals.photos > 0 && (
                            <p className="mt-1 text-muted-foreground">
                                <span className="text-figure">
                                    {formatFigure(totals.photos, 'thousands')}
                                </span>{' '}
                                {totals.photos === 1 ? 'foto' : 'fotos'},{' '}
                                <span className="text-figure">
                                    {formatFigure(totals.sales, 'thousands')}
                                </span>{' '}
                                {totals.sales === 1 ? 'venta' : 'ventas'}
                            </p>
                        )}
                    </div>

                    {events.length > 1 && (
                        <Select
                            value={eventId === null ? ALL : String(eventId)}
                            onValueChange={chooseEvent}
                        >
                            <SelectTrigger
                                aria-label="Evento"
                                className="h-11 w-full sm:w-72"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    Todos los eventos
                                </SelectItem>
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
                </header>

                {photos.length === 0 ? (
                    <EmptyState
                        icon={Images}
                        title="Aún no has vendido fotos"
                        description="Cada foto que se venda, suelta o en un paquete, aparece aquí con cuántas veces se vendió. Los paquetes cuentan cuando se reparten, al cerrar la subida."
                        actions={
                            <Button asChild className="h-11">
                                <Link href={photographerEvents()}>
                                    Ver eventos
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <ul className="grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                        {photos.map((photo, index) => (
                            <li key={photo.id}>
                                <SoldPhotoCard
                                    photo={photo}
                                    eager={index < 4}
                                    onOpen={() =>
                                        setOpen(
                                            views.findIndex(
                                                (view) => view.id === photo.id,
                                            ),
                                        )
                                    }
                                />
                            </li>
                        ))}
                    </ul>
                )}

                <PhotoLightbox
                    photos={views}
                    index={open}
                    onIndexChange={setOpen}
                    onClose={() => setOpen(null)}
                />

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
                            <span className="text-figure">
                                {pagination.total}
                            </span>
                        </p>
                        <PageLink href={pagination.nextUrl}>Siguiente</PageLink>
                    </nav>
                )}
            </div>
        </>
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

SoldPhotos.layout = {
    breadcrumbs: [
        { title: 'Mis ventas', href: dashboard() },
        { title: 'Fotos vendidas', href: soldPhotos() },
    ],
};
