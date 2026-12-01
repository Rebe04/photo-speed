import { Head } from '@inertiajs/react';
import { PersonFaces } from '@/components/person-faces';
import { index } from '@/routes/admin/bibs';
import bibs from '@/routes/admin/events/bibs';
import type { PersonFacesProps } from '@/types/bibs';

/**
 * «Caras de la persona» del admin (PersonFacesController::show, 1.37).
 */
export default function AdminBibPerson(props: PersonFacesProps) {
    return (
        <>
            <Head title={`Caras de la persona · ${props.event.name}`} />

            <div className="flex w-full max-w-6xl flex-col gap-8 p-4 lg:p-6">
                <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                    Caras de la persona
                </h1>

                <PersonFaces props={props} routes={bibs} />
            </div>
        </>
    );
}

AdminBibPerson.layout = (props: PersonFacesProps) => ({
    breadcrumbs: [
        { title: 'Dorsales', href: index() },
        { title: props.event.name, href: bibs.index(props.event.id) },
        {
            title: 'Caras de la persona',
            href: bibs.people.show([props.event.id, props.person.id]),
        },
    ],
});
