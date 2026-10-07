import { Head } from '@inertiajs/react';
import { BibReview } from '@/components/bib-review';
import { EventStatusBadge } from '@/components/event-status-badge';
import { index } from '@/routes/admin/bibs';
import bibs from '@/routes/admin/events/bibs';
import type { BibReviewProps } from '@/types/bibs';

type AdminEventBibsProps = BibReviewProps & { organizer: string };

/**
 * Identificación de dorsales del admin en un evento cualquiera
 * (BibReviewController::show).
 */
export default function AdminEventBibs({
    organizer,
    ...review
}: AdminEventBibsProps) {
    const { event } = review;

    return (
        <>
            <Head title={`Dorsales · ${event.name}`} />

            <div className="flex w-full max-w-6xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-3">
                    <EventStatusBadge status={event.status} />
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {event.name}
                    </h1>
                    <p className="text-muted-foreground">
                        Organiza {organizer}
                    </p>
                </header>

                <BibReview review={review} routes={bibs} />
            </div>
        </>
    );
}

AdminEventBibs.layout = (props: AdminEventBibsProps) => ({
    breadcrumbs: [
        { title: 'Dorsales', href: index() },
        { title: props.event.name, href: bibs.index(props.event.id) },
    ],
});
