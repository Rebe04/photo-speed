import { Form, Head } from '@inertiajs/react';
import EventController from '@/actions/App/Http/Controllers/Organizer/EventController';
import { EventForm } from '@/components/event-form';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/organizer/events';
import type { SportOption } from '@/types/events';

/**
 * Crear un evento en borrador (EventController@create). La portada se sube
 * después, en la edición.
 */
export default function CreateEvent({ sports }: { sports: SportOption[] }) {
    return (
        <>
            <Head title="Crear evento" />

            <div className="flex w-full max-w-2xl flex-col gap-6 p-4 lg:p-6">
                <div className="grid gap-1.5">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Crear evento
                    </h1>
                    <p className="text-muted-foreground">
                        Queda en borrador. Después subes la portada y lo
                        publicas cuando esté listo.
                    </p>
                </div>

                <Form
                    {...EventController.store.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <EventForm sports={sports} errors={errors} />

                            <Button
                                disabled={processing}
                                className="h-12 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                            >
                                Crear borrador
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

CreateEvent.layout = {
    breadcrumbs: [
        { title: 'Mis eventos', href: index() },
        { title: 'Crear evento', href: create() },
    ],
};
