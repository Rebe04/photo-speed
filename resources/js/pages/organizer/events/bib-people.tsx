import { Head } from '@inertiajs/react';
import { BibPeople } from '@/components/person-faces';
import { edit, index } from '@/routes/organizer/events';
import bibs from '@/routes/organizer/events/bibs';
import type { BibPeopleProps } from '@/types/bibs';

/**
 * «Personas del dorsal» del organizador (PersonFacesController::index, 1.37).
 */
export default function OrganizerBibPeople(props: BibPeopleProps) {
    return (
        <>
            <Head title={`Personas del dorsal · ${props.event.name}`} />

            <div className="flex w-full max-w-6xl flex-col gap-8 p-4 lg:p-6">
                <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                    Personas del dorsal
                </h1>

                <BibPeople props={props} routes={bibs} />
            </div>
        </>
    );
}

OrganizerBibPeople.layout = (props: BibPeopleProps) => ({
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        { title: props.event.name, href: edit(props.event.id) },
        { title: 'Dorsales', href: bibs.index(props.event.id) },
        {
            title: 'Personas del dorsal',
            href: bibs.people.index(props.event.id),
        },
    ],
});
