import { Form, Head, Link } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { create } from '@/routes/login-link';

type Props = {
    /** El enlace sirve, ya se usó, o venció o no es válido. */
    state: 'ready' | 'used' | 'invalid';
    /** La cuenta a la que entra, si el enlace sirve. */
    email: string | null;
    /** El mismo enlace, al que se envía el botón. */
    action: string;
};

/**
 * Abrir el enlace del correo (LoginLinkController@show, tarea 1.16): un
 * botón que entra. Los antivirus del correo abren los enlaces, pero no
 * pulsan el botón, así que no lo gastan.
 */
export default function LoginLinkConfirm({ state, email, action }: Props) {
    if (state !== 'ready') {
        return (
            <>
                <Head title="El enlace ya no sirve" />
                <div className="flex flex-col gap-6">
                    <p className="text-center text-sm text-muted-foreground">
                        {state === 'used'
                            ? 'Este enlace ya se usó: cada uno sirve una sola vez.'
                            : 'Este enlace venció o no está completo.'}{' '}
                        Pide uno nuevo y te llega a tu correo.
                    </p>
                    <Button asChild className="h-11 w-full">
                        <Link href={create()}>Pedir un enlace nuevo</Link>
                    </Button>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Entrar" />
            <Form action={action} method="post" className="flex flex-col gap-6">
                {({ processing }) => (
                    <>
                        <p className="text-center text-sm text-muted-foreground">
                            Vas a entrar como{' '}
                            <span className="text-foreground">{email}</span>.
                        </p>
                        <Button
                            className="h-11 w-full"
                            disabled={processing}
                            data-test="login-link-confirm-button"
                        >
                            {processing && (
                                <LoaderCircle className="h-4 w-4 animate-spin" />
                            )}
                            Entrar
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

LoginLinkConfirm.layout = {
    title: 'Entra a tu cuenta',
    description: 'Con el enlace que te enviamos al correo',
};
