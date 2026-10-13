import { Form, Head, Link } from '@inertiajs/react';
import { Check, Circle } from 'lucide-react';
import PhotographerApplicationController from '@/actions/App/Http/Controllers/Settings/PhotographerApplicationController';
import PhotographerProfileController from '@/actions/App/Http/Controllers/Settings/PhotographerProfileController';
import Heading from '@/components/heading';
import { IdentityFields } from '@/components/identity-fields';
import InputError from '@/components/input-error';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { edit as editPayoutAccount } from '@/routes/payout-account';
import { edit } from '@/routes/photographer-profile';
import type { Identity } from '@/types';

type PhotographerProfileProps = {
    profile: {
        displayName: string;
        bio: string | null;
        instagram: string | null;
        city: string;
        verified: boolean;
    } | null;
    /** La postulación para la verificación (1.3b). */
    application: {
        status: 'draft' | 'submitted' | 'rejected' | 'verified';
        rejectionReason: string | null;
        /** Tiene perfil, documento y cuenta de pago. */
        ready: boolean;
    };
    identity: Identity;
    hasPayoutAccount: boolean;
};

/**
 * Perfil público del fotógrafo y los datos con los que se verifica su
 * identidad (PhotographerProfileController). Es también su postulación:
 * con el perfil, el documento y la cuenta de pago la envía a revisión, y el
 * admin la verifica o la rechaza con un motivo (1.3b).
 */
export default function PhotographerProfile({
    profile,
    application,
    identity,
    hasPayoutAccount,
}: PhotographerProfileProps) {
    return (
        <>
            <Head title="Perfil de fotógrafo" />

            <h1 className="sr-only">Perfil de fotógrafo</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Perfil de fotógrafo"
                    description="Así te ven los organizadores y los competidores en los créditos de tus fotos"
                />

                <VerificationNotice application={application} />

                <Form
                    {...PhotographerProfileController.update.form()}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="display_name">
                                    Nombre público
                                </Label>
                                <Input
                                    id="display_name"
                                    name="display_name"
                                    defaultValue={profile?.displayName ?? ''}
                                    required
                                    maxLength={80}
                                    autoComplete="name"
                                    placeholder="Como firmas tus fotos"
                                    aria-invalid={
                                        errors.display_name ? true : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                                <InputError message={errors.display_name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="city">Ciudad</Label>
                                <Input
                                    id="city"
                                    name="city"
                                    defaultValue={profile?.city ?? ''}
                                    required
                                    maxLength={100}
                                    autoComplete="address-level2"
                                    placeholder="Medellín"
                                    aria-invalid={
                                        errors.city ? true : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                                <InputError message={errors.city} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="instagram">
                                    Instagram{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opcional)
                                    </span>
                                </Label>
                                <Input
                                    id="instagram"
                                    name="instagram"
                                    defaultValue={
                                        profile?.instagram
                                            ? `@${profile.instagram}`
                                            : ''
                                    }
                                    autoCapitalize="none"
                                    autoCorrect="off"
                                    placeholder="@tuusuario"
                                    aria-invalid={
                                        errors.instagram ? true : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                                <InputError message={errors.instagram} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="bio">
                                    Presentación{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opcional)
                                    </span>
                                </Label>
                                <Textarea
                                    id="bio"
                                    name="bio"
                                    rows={3}
                                    maxLength={500}
                                    defaultValue={profile?.bio ?? ''}
                                    placeholder="Qué fotografías y dónde"
                                    aria-invalid={errors.bio ? true : undefined}
                                />
                                <InputError message={errors.bio} />
                            </div>

                            <IdentityFields
                                identity={identity}
                                errors={errors}
                            />

                            <Button
                                disabled={processing}
                                className="h-12 w-full sm:h-9 sm:w-auto"
                            >
                                Guardar perfil
                            </Button>
                        </>
                    )}
                </Form>

                {(application.status === 'draft' ||
                    application.status === 'rejected') && (
                    <ApplicationSteps
                        hasProfile={profile !== null}
                        hasIdentity={Boolean(
                            identity.documentType && identity.documentNumber,
                        )}
                        hasPayoutAccount={hasPayoutAccount}
                        ready={application.ready}
                        resend={application.status === 'rejected'}
                    />
                )}
            </div>
        </>
    );
}

function VerificationNotice({
    application,
}: Pick<PhotographerProfileProps, 'application'>) {
    switch (application.status) {
        case 'verified':
            return (
                <StatusNotice tone="success" title="Perfil verificado">
                    Ya puedes inscribirte en los eventos. Tus ventas se liquidan
                    en la cuenta de pago que registraste.
                </StatusNotice>
            );
        case 'submitted':
            return (
                <StatusNotice
                    tone="warning"
                    title="Estamos revisando tu postulación"
                >
                    Revisamos tu documento y tu cuenta de pago, y te escribimos
                    al correo cuando terminemos. Mientras tanto puedes corregir
                    tus datos.
                </StatusNotice>
            );
        case 'rejected':
            return (
                <StatusNotice
                    tone="error"
                    title="No pudimos verificar tu postulación"
                >
                    <p>{application.rejectionReason}</p>
                    <p className="mt-1">
                        Corrige tus datos y envíala de nuevo.
                    </p>
                </StatusNotice>
            );
        default:
            return (
                <StatusNotice
                    tone="warning"
                    title="Tu perfil todavía no está verificado"
                >
                    Completa tu perfil, tu documento y tu cuenta de pago, y
                    envía tu postulación. Con el perfil verificado te inscribes
                    en los eventos.
                </StatusNotice>
            );
    }
}

/**
 * Lo que pide la verificación y el botón para enviar la postulación.
 */
function ApplicationSteps({
    hasProfile,
    hasIdentity,
    hasPayoutAccount,
    ready,
    resend,
}: {
    hasProfile: boolean;
    hasIdentity: boolean;
    hasPayoutAccount: boolean;
    ready: boolean;
    resend: boolean;
}) {
    const steps = [
        { done: hasProfile, label: 'Tu perfil guardado' },
        { done: hasIdentity, label: 'Tu documento de identidad' },
        {
            done: hasPayoutAccount,
            label: (
                <Link
                    href={editPayoutAccount()}
                    className="underline underline-offset-4"
                >
                    Tu cuenta de pago
                </Link>
            ),
        },
    ];

    return (
        <section
            aria-labelledby="application"
            className="grid gap-4 rounded-lg border bg-card p-4"
        >
            <h2 id="application" className="font-medium">
                Tu postulación
            </h2>
            <ul className="grid gap-2">
                {steps.map((step, index) => (
                    <li key={index} className="flex items-center gap-2 text-sm">
                        {step.done ? (
                            <Check
                                aria-hidden
                                className="size-4 text-success-foreground"
                            />
                        ) : (
                            <Circle
                                aria-hidden
                                className="size-4 text-muted-foreground"
                            />
                        )}
                        <span className="sr-only">
                            {step.done ? 'Listo: ' : 'Falta: '}
                        </span>
                        {step.label}
                    </li>
                ))}
            </ul>
            <Form
                {...PhotographerApplicationController.submit.form()}
                options={{ preserveScroll: true }}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-2">
                        <Button
                            type="submit"
                            disabled={!ready || processing}
                            className="h-11 w-full sm:w-auto sm:justify-self-start"
                        >
                            {resend
                                ? 'Enviar de nuevo a revisión'
                                : 'Enviar a revisión'}
                        </Button>
                        <InputError message={errors.application} />
                    </div>
                )}
            </Form>
        </section>
    );
}

PhotographerProfile.layout = {
    breadcrumbs: [{ title: 'Perfil de fotógrafo', href: edit() }],
};
