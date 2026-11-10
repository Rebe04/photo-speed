import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import AccountTypePicker from '@/components/account-type-picker';
import type { AccountType } from '@/components/account-type-picker';
import InputError from '@/components/input-error';
import { TermsCheckbox, TermsLink } from '@/components/legal/terms-checkbox';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Turnstile } from '@/components/turnstile';
import type { TurnstileHandle } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import legal from '@/routes/legal';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
    defaultAccountType: AccountType;
};

export default function Register({ passwordRules, defaultAccountType }: Props) {
    const turnstile = useRef<TurnstileHandle>(null);

    return (
        <>
            <Head title="Crear cuenta" />
            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                onFinish={() => turnstile.current?.reset()}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <AccountTypePicker
                                defaultValue={defaultAccountType}
                                error={errors.account_type}
                            />

                            <div className="grid gap-2">
                                <Label htmlFor="name">Nombre</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="name"
                                    name="name"
                                    placeholder="Nombre completo"
                                />
                                <InputError
                                    message={errors.name}
                                    className="mt-2"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    Correo electrónico
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    required
                                    autoComplete="email"
                                    name="email"
                                    placeholder="correo@ejemplo.com"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Contraseña</Label>
                                <PasswordInput
                                    id="password"
                                    required
                                    autoComplete="new-password"
                                    name="password"
                                    placeholder="Contraseña"
                                    passwordrules={passwordRules}
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirmar contraseña
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    name="password_confirmation"
                                    placeholder="Confirmar contraseña"
                                    passwordrules={passwordRules}
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <TermsCheckbox error={errors.terms}>
                                Acepto los{' '}
                                <TermsLink href={legal.terms.url()}>
                                    términos de uso
                                </TermsLink>{' '}
                                y la{' '}
                                <TermsLink href={legal.privacy.url()}>
                                    política de tratamiento de datos
                                </TermsLink>
                                . Si vendo fotos, también los{' '}
                                <TermsLink href={legal.photographers.url()}>
                                    términos para fotógrafos
                                </TermsLink>
                                . Declaro que soy mayor de edad, o el padre, la
                                madre o el acudiente del menor que usará la
                                cuenta (para vender fotos hay que ser mayor de
                                edad).
                            </TermsCheckbox>

                            <div className="mt-2">
                                <Turnstile ref={turnstile} action="register" />
                                <Button
                                    type="submit"
                                    className="w-full"
                                    data-test="register-user-button"
                                >
                                    {processing && <Spinner />}
                                    Crear cuenta
                                </Button>
                            </div>
                        </div>

                        <div className="text-center text-sm text-muted-foreground">
                            ¿Ya tienes una cuenta?{' '}
                            <TextLink href={login()}>Inicia sesión</TextLink>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

Register.layout = {
    title: 'Crea tu cuenta',
    description: 'Ingresa tus datos para crear tu cuenta',
};
