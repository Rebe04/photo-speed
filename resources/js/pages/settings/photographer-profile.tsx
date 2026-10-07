import { Form, Head, Link } from '@inertiajs/react';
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
    identity: Identity;
    hasPayoutAccount: boolean;
};

/**
 * Perfil público del fotógrafo y los datos con los que se verifica su
 * identidad (PhotographerProfileController).
 */
export default function PhotographerProfile({
    profile,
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

                <VerificationNotice
                    profile={profile}
                    hasPayoutAccount={hasPayoutAccount}
                />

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
            </div>
        </>
    );
}

function VerificationNotice({
    profile,
    hasPayoutAccount,
}: Pick<PhotographerProfileProps, 'profile' | 'hasPayoutAccount'>) {
    if (profile?.verified) {
        return (
            <StatusNotice tone="success" title="Perfil verificado">
                Tus ventas se liquidan en la cuenta de pago que registraste.
            </StatusNotice>
        );
    }

    if (profile && hasPayoutAccount) {
        return (
            <StatusNotice tone="warning" title="Estamos verificando tu perfil">
                Revisamos tu documento y tu cuenta de pago. Te escribimos al
                correo cuando terminemos.
            </StatusNotice>
        );
    }

    return (
        <StatusNotice
            tone="warning"
            title="Tu perfil todavía no está verificado"
        >
            Para verificarlo necesitamos estos datos y{' '}
            <Link
                href={editPayoutAccount()}
                className="text-foreground underline underline-offset-4"
            >
                tu cuenta de pago
            </Link>
            . Así podemos liquidar tus ventas.
        </StatusNotice>
    );
}

PhotographerProfile.layout = {
    breadcrumbs: [{ title: 'Perfil de fotógrafo', href: edit() }],
};
