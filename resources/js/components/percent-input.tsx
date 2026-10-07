import { useState } from 'react';
import type { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';
import { bpsToPercentInput, percentInputToBps } from '@/lib/format';
import { cn } from '@/lib/utils';

type PercentInputProps = Omit<
    ComponentProps<'input'>,
    'name' | 'defaultValue' | 'value' | 'onChange' | 'type'
> & {
    /** Campo que recibe el backend, en puntos básicos (1250 = 12,5%). */
    name: string;
    defaultBps?: number | null;
    onBpsChange?: (bps: number | null) => void;
};

/**
 * Porcentaje con hasta dos decimales («12,5»). El formulario envía los
 * puntos básicos en un campo oculto con el `name`; si lo escrito no es un
 * porcentaje válido, el campo va vacío y el backend lo rechaza.
 */
export function PercentInput({
    name,
    defaultBps,
    onBpsChange,
    className,
    ...props
}: PercentInputProps) {
    const [text, setText] = useState(
        defaultBps === null || defaultBps === undefined
            ? ''
            : bpsToPercentInput(defaultBps),
    );
    const bps = percentInputToBps(text);

    return (
        <div className="relative">
            <Input
                {...props}
                type="text"
                inputMode="decimal"
                autoComplete="off"
                value={text}
                onChange={(e) => {
                    setText(e.target.value);
                    onBpsChange?.(percentInputToBps(e.target.value));
                }}
                className={cn('pr-8 font-mono tabular-nums', className)}
            />
            <span
                aria-hidden
                className="pointer-events-none absolute inset-y-0 right-3 flex items-center text-muted-foreground"
            >
                %
            </span>
            <input type="hidden" name={name} value={bps ?? ''} />
        </div>
    );
}
