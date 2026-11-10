import { router, usePage } from '@inertiajs/react';
import { Camera, CircleAlert, LoaderCircle } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { SelfieNotice } from '@/components/public/selfie-notice';
import { Turnstile, TURNSTILE_FIELD } from '@/components/turnstile';
import type { TurnstileHandle } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * Búsqueda por selfie (docs/ESPECIFICACION.md §6, tarea 1.12b): un botón
 * junto al buscador por dorsal, con el aviso debajo. Al elegir la foto se
 * busca de una vez; el aviso queda a la vista antes de tocar el botón. Sin
 * `capture`: en el celular también deja elegir una foto de la carrera, que
 * compara mejor que una de otro día.
 *
 * En un evento sin dorsales (1.23) es la acción principal: `primary` le da
 * el botón lleno del buscador por dorsal.
 */
export function SelfieSearch({
    action,
    primary = false,
    className,
}: {
    /** URL de SelfieSearchController@store. Sin ella no busca (en /styleguide). */
    action?: string;
    /** El botón lleno, cuando no hay buscador por dorsal. */
    primary?: boolean;
    className?: string;
}) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const error = usePage().props.errors?.selfie ?? null;
    const [processing, setProcessing] = useState(false);
    // Protección contra bots (1.22): el token va con el selfie.
    const turnstile = useRef<TurnstileHandle>(null);

    const search = async (file: File) => {
        if (!action) {
            return;
        }

        // Se busca apenas se elige la foto: si Turnstile no ha terminado su
        // revisión (en el celular tarda unos segundos), se espera el token.
        setProcessing(true);
        const token = (await turnstile.current?.token()) ?? '';

        router.post(
            action,
            { selfie: file, [TURNSTILE_FIELD]: token },
            {
                forceFormData: true,
                // Solo al fallar: los resultados abren arriba.
                preserveScroll: 'errors',
                onFinish: () => {
                    setProcessing(false);
                    turnstile.current?.reset();

                    // Para poder elegir la misma foto otra vez.
                    if (input.current) {
                        input.current.value = '';
                    }
                },
            },
        );
    };

    return (
        <div className={cn('flex flex-col gap-3', className)}>
            <input
                ref={input}
                id={id}
                type="file"
                name="selfie"
                accept="image/jpeg,image/png,image/webp"
                className="sr-only"
                tabIndex={-1}
                aria-hidden
                onChange={(event) => {
                    const file = event.target.files?.[0];

                    if (file) {
                        void search(file);
                    }
                }}
            />
            <div>
                <Turnstile ref={turnstile} action="selfie-search" />
                <Button
                    type="button"
                    variant={primary ? 'default' : 'outline'}
                    size="lg"
                    className={cn(
                        'h-12 w-full text-base',
                        !primary && 'bg-transparent',
                    )}
                    disabled={processing}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : `${id}-notice`}
                    onClick={() => input.current?.click()}
                >
                    {processing ? (
                        <LoaderCircle className="animate-spin" />
                    ) : (
                        <Camera />
                    )}
                    {processing
                        ? 'Buscando tus fotos…'
                        : 'Buscar con un selfie'}
                </Button>
            </div>

            {error && (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="flex items-center gap-2 text-sm text-destructive-foreground"
                >
                    <CircleAlert aria-hidden className="size-4 shrink-0" />
                    {error}
                </p>
            )}
            <div id={`${id}-notice`}>
                <SelfieNotice purpose="buscar tus fotos en este evento" />
            </div>
        </div>
    );
}
