import { Form, Head } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useRef } from 'react';
import LoginLinkController from '@/actions/App/Http/Controllers/Auth/LoginLinkController';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Turnstile } from '@/components/turnstile';
import type { TurnstileHandle } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login } from '@/routes';

/**
 * Pedir el enlace para entrar sin contraseña (LoginLinkController, tarea
 * 1.16). La respuesta es la misma exista o no la cuenta.
 */
export default function LoginLink({ status }: { status?: string }) {
    const turnstile = useRef<TurnstileHandle>(null);

    return (
        <>
            <Head title="Entrar con tu correo" />

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-success-foreground">
                    {status}
                </div>
            )}

            <div className="space-y-6">
                <Form
                    {...LoginLinkController.store.form()}
                    onFinish={() => turnstile.current?.reset()}
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    Correo electrónico
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoComplete="email"
                                    autoFocus
                                    placeholder="correo@ejemplo.com"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="mt-6">
                                <Turnstile
                                    ref={turnstile}
                                    action="login-link"
                                />
                                <Button
                                    className="h-11 w-full"
                                    disabled={processing}
                                    data-test="login-link-button"
                                >
                                    {processing && (
                                        <LoaderCircle className="h-4 w-4 animate-spin" />
                                    )}
                                    Enviarme el enlace
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <div className="space-x-1 text-center text-sm text-muted-foreground">
                    <span>¿Tienes contraseña?</span>
                    <TextLink href={login()}>Inicia sesión</TextLink>
                </div>
            </div>
        </>
    );
}

LoginLink.layout = {
    title: 'Entra con tu correo',
    description:
        'Te enviamos un enlace para entrar sin contraseña y ver tus compras',
};
