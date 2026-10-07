import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Images } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { EventStatusBadge } from '@/components/event-status-badge';
import { Button } from '@/components/ui/button';
import { formatShortDate } from '@/lib/format';
import { index } from '@/routes/admin/bibs';
import { index as eventBibs } from '@/routes/admin/events/bibs';
import type { EventStatus } from '@/types/events';

type BibReviewEvent = {
    id: number;
    name: string;
    status: EventStatus;
    /** AAAA-MM-DD */
    eventDate: string;
    city: string;
    organizer: string;
    /** Sin dorsal confirmado y sin marcar como revisadas sin dorsal visible. */
    pendingCount: number;
    readyCount: number;
};

type AdminBibsProps = {
    events: BibReviewEvent[];
    pagination: {
        currentPage: number;
        lastPage: number;
        prevUrl: string | null;
        nextUrl: string | null;
    };
};

/**
 * Identificación de dorsales del admin (GetBibReviewEvents): los eventos con
 * fotos listas, primero los que tienen más fotos pendientes.
 */
export default function AdminBibs({ events, pagination }: AdminBibsProps) {
    return (
        <>
            <Head title="Dorsales" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-2">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Dorsales
                    </h1>
                    <p className="max-w-prose text-muted-foreground">
                        Las fotos que el OCR no leyó o leyó con dudas, en
                        cualquier evento. El organizador de cada evento también
                        puede identificarlas.
                    </p>
                </header>

                {events.length === 0 ? (
                    <EmptyState
                        icon={Images}
                        title="Todavía no hay fotos listas"
                        description="Cuando los fotógrafos suban fotos y terminemos de leer sus dorsales, los eventos aparecen aquí."
                    />
                ) : (
                    <ul className="grid gap-3">
                        {events.map((event) => (
                            <li key={event.id}>
                                <Link
                                    href={eventBibs(event.id)}
                                    className="flex items-center gap-4 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:bg-accent"
                                >
                                    <div className="grid min-w-0 flex-1 gap-1">
                                        <p className="truncate font-medium">
                                            {event.name}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {[
                                                formatShortDate(
                                                    event.eventDate,
                                                ),
                                                event.city,
                                                event.organizer,
                                            ].join(' · ')}
                                        </p>
                                        <EventStatusBadge
                                            status={event.status}
                                        />
                                    </div>
                                    <div className="text-right">
                                        <p className="text-figure text-2xl font-medium">
                                            {event.pendingCount}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {event.pendingCount === 1
                                                ? 'pendiente'
                                                : 'pendientes'}{' '}
                                            de{' '}
                                            <span className="text-figure">
                                                {event.readyCount}
                                            </span>
                                        </p>
                                    </div>
                                    <ChevronRight
                                        aria-hidden
                                        className="size-4 shrink-0 text-muted-foreground"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {pagination.lastPage > 1 && (
                    <nav aria-label="Páginas" className="flex gap-2">
                        {pagination.prevUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                <Link href={pagination.prevUrl}>Anterior</Link>
                            </Button>
                        )}
                        {pagination.nextUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                <Link href={pagination.nextUrl}>Siguiente</Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

AdminBibs.layout = {
    breadcrumbs: [{ title: 'Dorsales', href: index() }],
};
