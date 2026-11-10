import { Form, Head, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import FaceDataErasureController from '@/actions/App/Http/Controllers/Faces/FaceDataErasureController';
import InputError from '@/components/input-error';
import { SelfieNotice } from '@/components/public/selfie-notice';
import { SelfiePicker } from '@/components/public/selfie-picker';
import { StatusNotice } from '@/components/status-notice';
import { Turnstile } from '@/components/turnstile';
import type { TurnstileHandle } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * «Borrar mis datos» (docs/ESPECIFICACION.md §6, tarea 1.11d), con cuenta o
 * sin ella. La respuesta es siempre la misma: cualquiera puede subir la foto
 * de otra persona, y decir dónde la encontramos revelaría a qué carreras fue.
 */
export default function FaceDataErasure() {
    const erased = usePage().flash.faceDataErased === true;
    // Al terminar, el selfie elegido se descarta también de la pantalla.
    const [attempt, setAttempt] = useState(0);
    const turnstile = useRef<TurnstileHandle>(null);

    return (
        <>
            <Head title="Borrar mis datos" />

            <div className="mx-auto flex max-w-lg flex-col gap-8 px-4 py-10 sm:py-16">
                <header className="flex flex-col gap-3">
                    <h1 className="font-display text-4xl leading-[0.95] font-extrabold tracking-tight uppercase font-stretch-semi-expanded">
                        Borrar mis datos
                    </h1>
                    <p className="text-foreground/85">
                        Sube un selfie y borramos tu cara de los eventos donde
                        sales. Tus fotos se siguen encontrando por tu dorsal.
                    </p>
                </header>

                {erased && (
                    <StatusNotice tone="success" title="Listo">
                        Si tu cara estaba en algún evento, ya la borramos. Por
                        privacidad no te decimos dónde estaba: cualquiera puede
                        subir la foto de otra persona.
                    </StatusNotice>
                )}

                <dl className="flex flex-col gap-3 text-sm">
                    <div>
                        <dt className="font-medium">Qué borramos</dt>
                        <dd className="text-muted-foreground">
                            Los rasgos de tu cara en las fotos de los eventos,
                            con los que te encuentra la búsqueda por selfie.
                        </dd>
                    </div>
                    <div>
                        <dt className="font-medium">Qué se queda</dt>
                        <dd className="text-muted-foreground">
                            Las fotos y tu dorsal en ellas. Las compras no
                            cambian.
                        </dd>
                    </div>
                    <div>
                        <dt className="font-medium">Fotos nuevas</dt>
                        <dd className="text-muted-foreground">
                            Si después suben más fotos tuyas, vuelve a hacerlo.
                        </dd>
                    </div>
                </dl>

                <Form
                    {...FaceDataErasureController.store.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setAttempt((value) => value + 1)}
                    onFinish={() => turnstile.current?.reset()}
                    resetOnSuccess
                    className="flex flex-col gap-6 rounded-lg border border-border bg-card p-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="flex flex-col gap-2">
                                <SelfiePicker
                                    key={attempt}
                                    invalid={Boolean(errors.selfie)}
                                    describedBy="selfie-error"
                                />
                                <InputError
                                    id="selfie-error"
                                    message={errors.selfie}
                                    className="text-center"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    Correo{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opcional)
                                    </span>
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    autoComplete="email"
                                    aria-describedby="email-hint"
                                    aria-invalid={
                                        errors.email ? true : undefined
                                    }
                                    className="h-11"
                                />
                                <p
                                    id="email-hint"
                                    className="text-sm text-muted-foreground"
                                >
                                    Queda en el registro de tu solicitud.
                                </p>
                                <InputError message={errors.email} />
                            </div>

                            <div className="flex flex-col gap-3">
                                <div>
                                    <Turnstile
                                        ref={turnstile}
                                        action="face-data-erasure"
                                    />
                                    <Button
                                        type="submit"
                                        size="lg"
                                        className="h-12 w-full text-base"
                                        disabled={processing}
                                    >
                                        <Trash2 />
                                        {processing
                                            ? 'Buscando tu cara…'
                                            : 'Borrar mis datos'}
                                    </Button>
                                </div>
                                <SelfieNotice purpose="buscar tu cara y borrarla" />
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
