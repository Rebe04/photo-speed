import { Head, Link } from '@inertiajs/react';
import { CalendarPlus, ImageIcon, Plus } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { EventStatusBadge } from '@/components/event-status-badge';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { Button } from '@/components/ui/button';
import { formatEventDate } from '@/lib/format';
import { create, edit, index } from '@/routes/organizer/events';
import { index as sales } from '@/routes/organizer/events/sales';
import type { OrganizerEventSummary } from '@/types/events';

type EventsIndexProps = {
    events: OrganizerEventSummary[];
};

/**
 * «Mis eventos» del organizador (EventController@index): sus eventos, los
 * más próximos y recientes primero.
 */
export default function EventsIndex({ events }: EventsIndexProps) {
    const createButton = (
        <Button asChild className="h-11 sm:h-9">
            <Link href={create()}>
                <Plus aria-hidden />
                Crear evento
            </Link>
        </Button>
    );

    return (
        <>
            <Head title="Mis eventos" />

            <div className="flex flex-1 flex-col gap-6 p-4 lg:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Mis eventos
                    </h1>
                    {events.length > 0 && createButton}
                </div>

                {events.length === 0 ? (
                    <EmptyState
                        icon={CalendarPlus}
                        title="Aún no tienes eventos"
                        description="Crea tu primer evento en borrador. Cuando tenga portada, lo publicas y los fotógrafos pueden inscribirse."
                        actions={createButton}
                    />
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {events.map((event) => (
                            <li key={event.id}>
                                <EventCard event={event} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

function EventCard({ event }: { event: OrganizerEventSummary }) {
    return (
        <Link
            // Un evento cancelado (1.41) queda en solo lectura: sus ventas.
            href={
                event.status === 'cancelled' ? sales(event.id) : edit(event.id)
            }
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
                <EventStatusBadge status={event.status} />
                <h2 className="font-display text-lg leading-tight font-bold font-stretch-semi-expanded group-hover:underline group-hover:underline-offset-4">
                    {event.name}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {event.sport} · {formatEventDate(event.eventDate)} ·{' '}
                    {event.city}
                </p>
            </div>
        </Link>
    );
}

EventsIndex.layout = {
    breadcrumbs: [{ title: 'Mis eventos', href: index() }],
};
