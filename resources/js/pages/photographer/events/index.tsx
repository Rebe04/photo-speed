import { Head, Link } from '@inertiajs/react';
import { CalendarSearch, ImageIcon } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { EnrollmentStatusBadge } from '@/components/enrollment-status-badge';
import { SponsoredBadge } from '@/components/sponsored-badge';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { formatDeadline, formatEventDate } from '@/lib/format';
import { index, show } from '@/routes/photographer/events';
import type { PhotographerEventSummary } from '@/types/events';

type EventsIndexProps = {
    enrolled: PhotographerEventSummary[];
    available: PhotographerEventSummary[];
};

/**
 * Eventos del fotógrafo (Photographer\EventController@index): en los que
 * está inscrito y los que reciben inscripciones, los más próximos primero.
 */
export default function PhotographerEventsIndex({
    enrolled,
    available,
}: EventsIndexProps) {
    return (
        <>
            <Head title="Eventos" />

            <div className="flex flex-1 flex-col gap-8 p-4 lg:p-6">
                <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                    Eventos
                </h1>

                {enrolled.length > 0 && (
                    <EventSection title="Mis eventos" events={enrolled} />
                )}

                {available.length > 0 ? (
                    <EventSection
                        title="Inscripciones abiertas"
                        events={available}
                    />
                ) : (
                    <EmptyState
                        icon={CalendarSearch}
                        title="No hay inscripciones abiertas"
                        description="Cuando un organizador publique un evento, aparece aquí para que te inscribas."
                    />
                )}
            </div>
        </>
    );
}

function EventSection({
    title,
    events,
}: {
    title: string;
    events: PhotographerEventSummary[];
}) {
    return (
        <section className="grid gap-3">
            <h2 className="flex items-baseline gap-2 text-lg font-semibold">
                {title}
                <span className="text-exif text-muted-foreground">
                    {events.length}
                </span>
            </h2>
            <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                {events.map((event) => (
                    <li key={event.slug}>
                        <EventCard event={event} />
                    </li>
                ))}
            </ul>
        </section>
    );
}

function EventCard({ event }: { event: PhotographerEventSummary }) {
    return (
        <Link
            href={show(event.slug)}
            className="group flex h-full flex-col overflow-hidden rounded-lg border bg-card transition-colors hover:border-foreground/30 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        >
            <div className="relative aspect-[3/2] bg-muted">
                {event.cover ? (
                    <ResponsiveImage
                        picture={event.cover}
                        sizes="(min-width: 1280px) 33vw, (min-width: 640px) 50vw, 100vw"
                        className="size-full object-cover"
                    />
                ) : (
                    <div className="flex size-full items-center justify-center text-muted-foreground">
                        <ImageIcon aria-hidden className="size-6" />
                        <span className="sr-only">Sin portada</span>
                    </div>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-2 p-4">
                {(event.enrollmentStatus || event.sponsored) && (
                    <div className="flex flex-wrap gap-2">
                        {event.enrollmentStatus && (
                            <EnrollmentStatusBadge
                                status={event.enrollmentStatus}
                            />
                        )}
                        {/* Cobra por fuera, con el organizador (1.28). */}
                        {event.sponsored && <SponsoredBadge />}
                    </div>
                )}
                <h3 className="font-display text-lg leading-tight font-bold font-stretch-semi-expanded group-hover:underline group-hover:underline-offset-4">
                    {event.name}
                </h3>
                <p className="text-sm text-muted-foreground">
                    {event.sport} · {formatEventDate(event.eventDate)} ·{' '}
                    {event.city}
                </p>
                {event.enrollmentStatus === null && (
                    <p className="mt-auto pt-2 text-sm">
                        {event.spotsLeft === null
                            ? 'Sin límite de fotógrafos'
                            : event.spotsLeft === 0
                              ? 'Sin cupos'
                              : `${event.spotsLeft} ${event.spotsLeft === 1 ? 'cupo libre' : 'cupos libres'}`}
                        {' · '}
                        {event.enrollmentMode === 'approval'
                            ? 'con aprobación'
                            : 'inscripción inmediata'}
                        <span className="block text-muted-foreground">
                            Cierra el {formatDeadline(event.enrollmentClosesAt)}
                        </span>
                    </p>
                )}
            </div>
        </Link>
    );
}

PhotographerEventsIndex.layout = {
    breadcrumbs: [{ title: 'Eventos', href: index() }],
};
