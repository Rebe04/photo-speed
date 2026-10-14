import { Form, Head, Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import OrganizerProfileController from '@/actions/App/Http/Controllers/Settings/OrganizerProfileController';
import Heading from '@/components/heading';
import { IdentityFields } from '@/components/identity-fields';
import InputError from '@/components/input-error';
import { TermsCheckbox, TermsLink } from '@/components/legal/terms-checkbox';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import legal from '@/routes/legal';
import { edit } from '@/routes/organizer-profile';
import { edit as editPayoutAccount } from '@/routes/payout-account';
import type { Identity, OrganizerProfileStatus } from '@/types';

type OrganizerProfileProps = {
    profile: {
        organizationName: string;
        nit: string | null;
        status: OrganizerProfileStatus;
        rejectionReason: string | null;
    } | null;
    identity: Identity;
};

const submitLabels: Record<OrganizerProfileStatus | 'new', string> = {
    new: 'Enviar solicitud',
    pending: 'Actualizar solicitud',
    rejected: 'Enviar de nuevo',
    approved: 'Guardar perfil',
};

/**
 * Solicitud para organizar eventos y, una vez aprobada, perfil del
 * organizador (OrganizerProfileController).
 */
export default function OrganizerProfile({
    profile,
    identity,
}: OrganizerProfileProps) {
    const status = profile?.status ?? 'new';
    const approved = status === 'approved';

    return (
        <>
            <Head
                title={approved ? 'Perfil de organizador' : 'Organizar eventos'}
            />

            <h1 className="sr-only">
                {approved ? 'Perfil de organizador' : 'Organizar eventos'}
            </h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={
                        approved ? 'Perfil de organizador' : 'Organizar eventos'
                    }
                    description={
                        approved
                            ? 'Los datos de la organización que publica tus eventos'
                            : 'Cuéntanos quién organiza. Revisamos la solicitud y te escribimos al correo.'
                    }
                />

                {status === 'pending' && (
                    <StatusNotice
                        tone="warning"
                        title="Tu solicitud está en revisión"
                    >
                        Te escribimos al correo cuando la revisemos. Mientras
                        tanto puedes corregir tus datos.
                    </StatusNotice>
                )}

                {status === 'rejected' && (
                    <StatusNotice
                        tone="error"
                        title="No pudimos aprobar tu solicitud"
                    >
                        <p>{profile?.rejectionReason}</p>
                        <p className="mt-1">
                            Corrige tus datos y envíala de nuevo.
                        </p>
                    </StatusNotice>
                )}

                {approved && (
                    <StatusNotice
                        tone="success"
                        title="Ya puedes organizar eventos"
                    >
                        Para recibir tu parte de las ventas,{' '}
                        <Link
                            href={editPayoutAccount()}
                            className="text-foreground underline underline-offset-4"
                        >
                            registra tu cuenta de pago
                        </Link>
                        .
                    </StatusNotice>
                )}

                <Form
                    {...OrganizerProfileController.update.form()}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="organization_name">
                                    Nombre de la organización
                                </Label>
                                <Input
                                    id="organization_name"
                                    name="organization_name"
                                    defaultValue={
                                        profile?.organizationName ?? ''
                                    }
                                    required
                                    maxLength={120}
                                    autoComplete="organization"
                                    placeholder="Club, liga, fundación o empresa"
                                    aria-invalid={
                                        errors.organization_name
                                            ? true
                                            : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                                <InputError
                                    message={errors.organization_name}
                                />
                            </div>

                            {approved ? (
                                <div className="grid gap-2">
                                    <p className="text-sm font-medium">NIT</p>
                                    <p className="text-exif">
                                        {profile?.nit ?? 'Sin NIT'}
                                    </p>
                                    <p className="flex items-start gap-2 text-sm text-muted-foreground">
                                        <Lock className="mt-0.5 size-4 shrink-0" />
                                        Ya verificamos la organización. Si
                                        necesitas cambiar el NIT, escríbenos.
                                    </p>
                                </div>
                            ) : (
                                <div className="grid gap-2">
                                    <Label htmlFor="nit">
                                        NIT{' '}
                                        <span className="font-normal text-muted-foreground">
                                            (si la organización tiene)
                                        </span>
                                    </Label>
                                    <Input
                                        id="nit"
                                        name="nit"
                                        inputMode="numeric"
                                        autoComplete="off"
                                        defaultValue={profile?.nit ?? ''}
                                        placeholder="900123456-7"
                                        aria-describedby="nit-hint"
                                        aria-invalid={
                                            errors.nit ? true : undefined
                                        }
                                        className="h-11 font-mono tabular-nums sm:h-9"
                                    />
                                    <p
                                        id="nit-hint"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Con el dígito de verificación, como
                                        aparece en el RUT.
                                    </p>
                                    <InputError message={errors.nit} />
                                </div>
                            )}

                            <IdentityFields
                                identity={identity}
                                errors={errors}
                            />

                            {!approved && (
                                <TermsCheckbox error={errors.terms}>
                                    Acepto los{' '}
                                    <TermsLink href={legal.organizers.url()}>
                                        términos para organizadores
                                    </TermsLink>
                                    : informo a los participantes de mis eventos
                                    y obtengo su autorización para las fotos y
                                    el reconocimiento facial. Declaro que soy
                                    mayor de 18 años.
                                </TermsCheckbox>
                            )}

                            <Button
                                disabled={processing}
                                className="h-12 w-full sm:h-9 sm:w-auto"
                            >
                                {submitLabels[status]}
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

OrganizerProfile.layout = {
    breadcrumbs: [{ title: 'Organizar eventos', href: edit() }],
};
