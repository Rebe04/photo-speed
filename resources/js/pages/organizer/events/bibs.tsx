import { Head } from '@inertiajs/react';
import { BibReview } from '@/components/bib-review';
import { EventStatusBadge } from '@/components/event-status-badge';
import { EventTabs } from '@/components/event-tabs';
import { edit, index } from '@/routes/organizer/events';
import bibs from '@/routes/organizer/events/bibs';
import type { BibReviewProps } from '@/types/bibs';

type EventBibsPageProps = BibReviewProps & {
    rulesMissing: boolean;
    /** Patrocinado: sin la pestaña de cupones (1.28). */
    sponsored: boolean;
};

/**
 * Identificación de dorsales en un evento del organizador
 * (EventBibController): las fotos que el OCR no leyó o leyó con dudas.
 */
export default function EventBibsPage({
    rulesMissing,
    sponsored,
    ...review
}: EventBibsPageProps) {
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
                    <p className="max-w-prose text-muted-foreground">
                        Las fotos sin dorsal confirmado no aparecen cuando un
                        competidor busca su número, pero se siguen vendiendo en
                        el apartado de fotos sin identificar.
                    </p>
                </header>

                <EventTabs
                    eventId={event.id}
                    current="bibs"
                    status={event.status}
                    sponsored={sponsored}
                    rulesMissing={rulesMissing}
                />

                <BibReview review={review} routes={bibs} />
            </div>
        </>
    );
}

EventBibsPage.layout = (props: EventBibsPageProps) => ({
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        { title: props.event.name, href: edit(props.event.id) },
        { title: 'Dorsales', href: bibs.index(props.event.id) },
    ],
});
