import { useState } from 'react';
import type { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';
import { formatThousands } from '@/lib/format';
import { cn } from '@/lib/utils';

type MoneyInputProps = Omit<
    ComponentProps<'input'>,
    'name' | 'defaultValue' | 'value' | 'onChange' | 'type'
> & {
    /** Campo que recibe el backend, con el valor en pesos enteros. */
    name: string;
    defaultValue?: number | null;
    onValueChange?: (value: number | null) => void;
};

/**
 * Precio en pesos colombianos. Se escribe «45000» y se ve «45.000»; el
 * formulario envía el entero en un campo oculto con el `name`.
 */
export function MoneyInput({
    name,
    defaultValue,
    onValueChange,
    className,
    ...props
}: MoneyInputProps) {
    const [value, setValue] = useState<number | null>(defaultValue ?? null);

    return (
        <div className="relative">
            <span
                aria-hidden
                className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted-foreground"
            >
                $
            </span>
            <Input
                {...props}
                type="text"
                inputMode="numeric"
                autoComplete="off"
                value={value === null ? '' : formatThousands(value)}
                onChange={(e) => {
                    const digits = e.target.value
                        .replace(/\D/g, '')
                        .slice(0, 9);
                    const next = digits === '' ? null : Number(digits);
                    setValue(next);
                    onValueChange?.(next);
                }}
                className={cn('pl-7 font-mono tabular-nums', className)}
            />
            <input type="hidden" name={name} value={value ?? ''} />
        </div>
    );
}
