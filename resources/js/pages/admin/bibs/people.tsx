import { Head } from '@inertiajs/react';
import { BibPeople } from '@/components/person-faces';
import { index } from '@/routes/admin/bibs';
import bibs from '@/routes/admin/events/bibs';
import type { BibPeopleProps } from '@/types/bibs';

/**
 * «Personas del dorsal» del admin (PersonFacesController::index, 1.37).
 */
export default function AdminBibPeople(props: BibPeopleProps) {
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

AdminBibPeople.layout = (props: BibPeopleProps) => ({
    breadcrumbs: [
        { title: 'Dorsales', href: index() },
        { title: props.event.name, href: bibs.index(props.event.id) },
        {
            title: 'Personas del dorsal',
            href: bibs.people.index(props.event.id),
        },
    ],
});
