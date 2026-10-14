import { Form, Head } from '@inertiajs/react';
import { Camera, CircleCheck, Wallet } from 'lucide-react';
import PhotographerApplicationController from '@/actions/App/Http/Controllers/Settings/PhotographerApplicationController';
import Heading from '@/components/heading';
import { TermsCheckbox, TermsLink } from '@/components/legal/terms-checkbox';
import { Button } from '@/components/ui/button';
import legal from '@/routes/legal';
import { edit } from '@/routes/photographer-profile';

const steps = [
    {
        icon: Camera,
        title: 'Pide el rol de fotógrafo',
        text: 'Aceptas los términos para fotógrafos y tu cuenta queda lista para vender.',
    },
    {
        icon: Wallet,
        title: 'Completa tu postulación',
        text: 'Tu perfil público, tu documento de identidad y la cuenta donde te pagamos, siempre a tu nombre.',
    },
    {
        icon: CircleCheck,
        title: 'Te verificamos',
        text: 'Revisamos tus datos y te escribimos al correo. Con el perfil verificado te inscribes en los eventos.',
    },
];

/**
 * Pedir el rol de fotógrafo desde una cuenta que ya existe
 * (PhotographerProfileController, tarea 1.3b). Es lo mismo que registrarse
 * con «Soy fotógrafo»: después sigue la postulación para la verificación.
 */
export default function BecomePhotographer() {
    return (
        <>
            <Head title="Vender mis fotos" />

            <h1 className="sr-only">Vender mis fotos</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Vender mis fotos"
                    description="Sube tus fotos de los eventos y gana con cada venta."
                />

                <ol className="grid gap-4">
                    {steps.map((step, index) => (
                        <li key={step.title} className="flex gap-3">
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-full border text-figure text-sm">
                                {index + 1}
                            </span>
                            <div>
                                <p className="flex items-center gap-2 font-medium">
                                    <step.icon
                                        aria-hidden
                                        className="size-4 text-muted-foreground"
                                    />
                                    {step.title}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {step.text}
                                </p>
                            </div>
                        </li>
                    ))}
                </ol>

                <Form
                    {...PhotographerApplicationController.become.form()}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <TermsCheckbox error={errors.terms}>
                                Acepto los{' '}
                                <TermsLink href={legal.photographers.url()}>
                                    términos para fotógrafos
                                </TermsLink>{' '}
                                y declaro que soy mayor de 18 años.
                            </TermsCheckbox>

                            <Button
                                type="submit"
                                className="h-11"
                                disabled={processing}
                            >
                                Quiero vender mis fotos
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

BecomePhotographer.layout = {
    breadcrumbs: [{ title: 'Vender mis fotos', href: edit() }],
};
