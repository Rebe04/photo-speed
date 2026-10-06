import { m, useReducedMotionConfig } from 'motion/react';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';

const DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

const thousandsFormat = new Intl.NumberFormat('es-CO', {
    maximumFractionDigits: 0,
});

const copFormat = new Intl.NumberFormat('es-CO', {
    style: 'currency',
    currency: 'COP',
    maximumFractionDigits: 0,
});

export type FigureFormat = 'plain' | 'thousands' | 'cop';

/**
 * `plain` deja el valor tal cual (dorsales: «0042» conserva los ceros),
 * `thousands` agrupa con punto (12.480) y `cop` da formato de precio ($ 45.000).
 */
export function formatFigure(
    value: number | string,
    format: FigureFormat = 'plain',
): string {
    if (format === 'plain' || typeof value === 'string') {
        return String(value);
    }

    return format === 'cop'
        ? copFormat.format(value)
        : thousandsFormat.format(value);
}

type NumberRollProps = {
    /** Número (precio, contador) o texto con dígitos (dorsal). */
    value: number | string;
    format?: FigureFormat;
    /** Texto para lectores de pantalla, si la cifra sola no se entiende («Dorsal 1234»). */
    label?: string;
    /** Rueda desde 0 al montarse. Por defecto la primera cifra aparece quieta. */
    rollOnMount?: boolean;
    className?: string;
};

/**
 * «Tablero de tiempos»: cada dígito rueda hasta su valor cuando la cifra cambia.
 * Usa la fuente mono con dígitos de ancho fijo (text-figure); no le pases
 * otra familia tipográfica.
 */
export function NumberRoll({
    value,
    format = 'plain',
    label,
    rollOnMount = false,
    className,
}: NumberRollProps) {
    const reduced = useReducedMotionConfig();
    const text = formatFigure(value, format);
    const characters = Array.from(text);

    return (
        <span
            // leading-none va al final: un text-xl del llamador también fija el
            // interlineado y desalinearía las ruedas de la línea base.
            className={cn(
                'relative inline-block text-figure whitespace-nowrap',
                className,
                'leading-none',
            )}
        >
            <span className="sr-only">{label ?? text}</span>
            {/* Copia invisible: da el ancho y la línea base correctos. */}
            <span aria-hidden className="invisible">
                {text}
            </span>
            <span aria-hidden className="absolute inset-0 flex">
                {characters.map((character, index) => {
                    // La clave cuenta desde la derecha: al pasar de 99 a 100
                    // las unidades y decenas conservan su rueda.
                    const position = characters.length - index;

                    if (!/\d/.test(character)) {
                        return <span key={`s${position}`}>{character}</span>;
                    }

                    return (
                        <span
                            key={`d${position}`}
                            className="relative h-[1em] w-[1ch] overflow-hidden"
                        >
                            <m.span
                                className="absolute inset-x-0 top-0 flex flex-col"
                                // No depende de reduced: así el HTML del
                                // servidor coincide con el del cliente.
                                initial={rollOnMount ? { y: '0%' } : false}
                                animate={{ y: `${Number(character) * -10}%` }}
                                transition={
                                    reduced ? { duration: 0 } : spring.settle
                                }
                            >
                                {DIGITS.map((digit) => (
                                    <span key={digit} className="h-[1em]">
                                        {digit}
                                    </span>
                                ))}
                            </m.span>
                        </span>
                    );
                })}
            </span>
        </span>
    );
}
