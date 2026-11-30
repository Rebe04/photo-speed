import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { PurchasedArchive } from '@/components/public/purchased-archive';
import { PurchasedPackages } from '@/components/public/purchased-packages';
import { PurchasedPhotoGrid } from '@/components/public/purchased-photo-grid';
import { formatEventDate } from '@/lib/format';
import { index as purchases } from '@/routes/purchases';
import type { PublicEvent } from '@/types/media';
import type { PhotoArchive, Purchase } from '@/types/purchases';

type PurchasedEventPageProps = Purchase & {
    event: PublicEvent;
    /** null con menos de dos fotos. */
    archive: PhotoArchive | null;
};

/**
 * Lo comprado en un evento (PurchaseController@show, tarea 1.16): cómo va
 * cada paquete y todas las fotos para descargar, sin marca de agua, una a
 * una o todas en un ZIP (2.11).
 */
export default function PurchasedEventPage({
    event,
    photos,
    packages,
    archive,
}: PurchasedEventPageProps) {
    return (
        <>
            <Head title={`Mis fotos · ${event.name}`} />

            <div className="mx-auto flex max-w-5xl flex-col gap-6 px-4 pt-6 pb-16 sm:px-6 lg:pt-10">
                <Link
                    href={purchases()}
                    className="inline-flex h-11 items-center gap-2 self-start text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft aria-hidden className="size-4" />
                    Mis compras
                </Link>

                <header className="flex flex-col gap-2">
                    <p className="text-exif text-muted-foreground">
                        {formatEventDate(event.date)} · {event.city}
                    </p>
                    <h1 className="font-display text-4xl leading-none font-extrabold uppercase font-stretch-semi-expanded sm:text-5xl">
                        {event.name}
                    </h1>
                </header>

                <PurchasedPackages packages={packages} />

                {photos.length > 0 ? (
                    <section className="flex flex-col gap-4">
                        <h2 className="font-display text-xl font-bold font-stretch-semi-expanded">
                            <span className="text-figure">{photos.length}</span>{' '}
                            {photos.length === 1
                                ? 'foto para descargar'
                                : 'fotos para descargar'}
                        </h2>
                        {archive && (
                            <PurchasedArchive
                                archive={archive}
                                className="sm:max-w-md"
                            />
                        )}
                        <PurchasedPhotoGrid photos={photos} />
                    </section>
                ) : (
                    <p className="text-muted-foreground">
                        Todavía no hay fotos para descargar en este evento.
                    </p>
                )}
            </div>
        </>
    );
}
