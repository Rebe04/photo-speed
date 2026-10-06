import { router } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useId, useState } from 'react';
import type { FormEvent } from 'react';
import { NumberRoll } from '@/components/motion/number-roll';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type BibSearchProps = {
    /** URL de resultados; el dorsal va como ?dorsal=. */
    action: string;
    range: [number, number];
    /** Dorsales de ejemplo para la demo. */
    suggestions?: string[];
    initialBib?: string;
    className?: string;
};

/**
 * Buscador por dorsal: la acción principal del evento. El número escrito se
 * muestra como un tablero de tiempos (NumberRoll); el input real queda debajo,
 * transparente, para que el teclado, el cursor y los lectores de pantalla
 * funcionen como siempre.
 */
export function BibSearch({
    action,
    range,
    suggestions = [],
    initialBib = '',
    className,
}: BibSearchProps) {
    const id = useId();
    const [bib, setBib] = useState(initialBib);
    const [error, setError] = useState<string | null>(null);
    const digits = String(range[1]).length;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const value = Number(bib);

        if (bib === '') {
            setError('Escribe tu número de dorsal.');

            return;
        }

        if (value < range[0] || value > range[1]) {
            setError(
                `Ese dorsal no está en este evento. Van del ${range[0]} al ${range[1]}.`,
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
                            {'0'.repeat(digits)}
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
                    Dorsales del {range[0]} al {range[1]}.
                    {suggestions.length > 0 && (
                        <>
                            {' '}
                            Prueba con{' '}
                            {suggestions.map((suggestion, index) => (
                                <span key={suggestion}>
                                    {index > 0 && ' o '}
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setBib(suggestion);
                                            setError(null);
                                        }}
                                        className="text-figure text-foreground underline underline-offset-2"
                                    >
                                        {suggestion}
                                    </button>
                                </span>
                            ))}
                            .
                        </>
                    )}
                </p>
            )}

            <Button type="submit" size="lg" className="h-12 text-base">
                Buscar mis fotos
            </Button>
        </form>
    );
}
