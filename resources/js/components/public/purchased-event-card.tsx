import { Link } from '@inertiajs/react';
import { ChevronRight, Clock } from 'lucide-react';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { formatShortDate } from '@/lib/format';
import type { PurchasedEvent } from '@/types/purchases';

/**
 * Un evento en Mis compras (tarea 1.16): portada, fecha, cuántas fotos se
 * pueden descargar y si un paquete sin fotos espera al comprador.
 */
export function PurchasedEventCard({ event }: { event: PurchasedEvent }) {
    return (
        <Link
            href={event.url}
            className="group flex items-center gap-4 rounded-lg border bg-card p-3 transition-colors duration-(--motion-instant) hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        >
            <div className="size-20 shrink-0 overflow-hidden rounded-sm bg-muted">
                {event.cover && (
                    <ResponsiveImage
                        picture={event.cover}
                        sizes="80px"
                        className="size-full object-cover"
                    />
                )}
            </div>
            <div className="flex min-w-0 flex-1 flex-col gap-1">
                <p className="text-exif text-muted-foreground">{event.sport}</p>
                <h2 className="font-display text-base leading-tight font-bold text-balance font-stretch-semi-condensed sm:text-lg">
                    {event.name}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {formatShortDate(event.date)} · {event.city} ·{' '}
                    <span className="text-figure text-foreground">
                        {event.photoCount}
                    </span>{' '}
                    {event.photoCount === 1 ? 'foto' : 'fotos'}
                </p>
                {event.needsAction && (
                    <p className="flex items-center gap-1.5 text-sm text-warning-foreground">
                        <Clock aria-hidden className="size-4" />
                        Tu paquete espera que encuentres tus fotos
                    </p>
                )}
            </div>
            <ChevronRight
                aria-hidden
                className="size-5 shrink-0 text-muted-foreground transition-transform duration-(--motion-instant) group-hover:translate-x-0.5"
            />
        </Link>
    );
}
