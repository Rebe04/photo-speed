import { router, usePage } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useId, useState } from 'react';
import type { FormEvent } from 'react';
import { NumberRoll } from '@/components/motion/number-roll';
import { Button } from '@/components/ui/button';
import { formatBib } from '@/lib/bib';
import { cn } from '@/lib/utils';

type BibSearchProps = {
    /** URL de resultados; el dorsal va como ?dorsal=. */
    action: string;
    /** null: el evento no fijó rango de dorsales. */
    range: [number, number] | null;
    /** Cifras de los dorsales si se imprimen con ceros (1.34): el rango se muestra «del 001 al 999». */
    bibDigits?: number | null;
    initialBib?: string;
    /** Enfoca el campo al aparecer (al abrirlo desde «Buscar por dorsal»). */
    autoFocus?: boolean;
    className?: string;
};

/** Cifras de un dorsal sin rango (App\Support\BibNumber::MAX_LENGTH). */
const MAX_DIGITS = 10;

/**
 * Buscador por dorsal. En la página del evento se abre desde «Buscar por
 * dorsal» cuando hay búsqueda por selfie. El número escrito se
 * muestra como un tablero de tiempos (NumberRoll); el input real queda debajo,
 * transparente, para que el teclado, el cursor y los lectores de pantalla
 * funcionen como siempre.
 */
export function BibSearch({
    action,
    range,
    bibDigits = null,
    initialBib = '',
    autoFocus = false,
    className,
}: BibSearchProps) {
    const id = useId();
    // Un dorsal que el servidor rechazó vuelve a la página del evento con su error.
    const serverError = usePage().props.errors?.dorsal ?? null;
    const [bib, setBib] = useState(initialBib);
    const [error, setError] = useState<string | null>(serverError);
    // Con ceros, el dorsal se puede escribir completo («005»).
    const digits = range
        ? Math.max(String(range[1]).length, bibDigits ?? 0)
        : MAX_DIGITS;
    const shown = (bib: number) => formatBib(bib, bibDigits);
    // Sin rango, el tablero muestra cuatro ceros: diez no caben en el celular.
    const placeholder = '0'.repeat(range ? digits : 4);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const value = Number(bib);

        if (bib === '') {
            setError('Escribe tu número de dorsal.');

            return;
        }

        if (range && (value < range[0] || value > range[1])) {
            setError(
                `Ese dorsal no está en este evento. Van del ${shown(range[0])} al ${shown(range[1])}.`,
            );

            return;
        }

        setError(null);
        router.get(action, { dorsal: String(value) });
    };

    return (
        <form
            onSubmit={submit}
            className={cn('flex flex-col gap-3', className)}
            noValidate
        >
            <label htmlFor={id} className="text-exif text-muted-foreground">
                Tu número de dorsal
            </label>
            <div className="relative">
                <input
                    id={id}
                    autoFocus={autoFocus}
                    inputMode="numeric"
                    autoComplete="off"
                    enterKeyHint="search"
                    maxLength={digits}
                    value={bib}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : `${id}-hint`}
                    onChange={(event) => {
                        setBib(
                            event.target.value
                                .replace(/\D/g, '')
                                .slice(0, digits),
                        );
                        setError(null);
                    }}
                    className="h-20 w-full rounded-md border border-input bg-card px-5 text-figure text-5xl text-transparent caret-primary outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive-foreground"
                />
                {/* Tablero de tiempos: decorativo, el valor real está en el input. */}
                <div
                    aria-hidden
                    className="pointer-events-none absolute inset-y-0 left-5 flex items-center text-5xl"
                >
                    {bib ? (
                        <NumberRoll value={bib} />
                    ) : (
                        <span className="text-figure leading-none text-muted-foreground/50">
                            {placeholder}
                        </span>
                    )}
                </div>
            </div>

            {error ? (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="flex items-center gap-2 text-sm text-destructive-foreground"
                >
                    <CircleAlert aria-hidden className="size-4 shrink-0" />
                    {error}
                </p>
            ) : (
                <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                    {range
                        ? `Dorsales del ${shown(range[0])} al ${shown(range[1])}.`
                        : 'El número que llevas en el pecho.'}
                </p>
            )}

            <Button type="submit" size="lg" className="h-12 text-base">
                Buscar mis fotos
            </Button>
        </form>
    );
}
