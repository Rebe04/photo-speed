import { Landmark, Smartphone } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { FrameCorners } from '@/components/brand/frame-corners';
import InputError from '@/components/input-error';
import type { PayoutMethod } from '@/types';

const options: {
    value: PayoutMethod;
    title: string;
    description: string;
    icon: LucideIcon;
}[] = [
    {
        value: 'bank_transfer',
        title: 'Transferencia',
        description: 'A una cuenta de ahorros o corriente.',
        icon: Landmark,
    },
    {
        value: 'nequi',
        title: 'Nequi',
        description: 'Al celular de tu cuenta Nequi.',
        icon: Smartphone,
    },
];

type Props = {
    value: PayoutMethod | null;
    onChange: (method: PayoutMethod) => void;
    error?: string;
};

/**
 * Método de pago, con el mismo encuadre de AccountTypePicker. Es controlado:
 * la página muestra los campos del método elegido.
 */
export function PayoutMethodPicker({ value, onChange, error }: Props) {
    return (
        <fieldset className="grid gap-2">
            <legend className="mb-3 text-sm leading-none font-medium">
                ¿Cómo quieres recibir tus pagos?
            </legend>
            <div className="grid gap-3 sm:grid-cols-2">
                {options.map((option) => (
                    <label
                        key={option.value}
                        className="group relative flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:border-foreground/40 has-checked:border-foreground has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                    >
                        <FrameCorners
                            size={10}
                            className="absolute -inset-1 opacity-0 group-has-checked:opacity-100"
                        />
                        <input
                            type="radio"
                            name="method"
                            value={option.value}
                            checked={value === option.value}
                            onChange={() => onChange(option.value)}
                            required
                            className="sr-only"
                        />
                        <option.icon
                            className="mt-0.5 size-5 shrink-0 text-muted-foreground group-has-checked:text-foreground"
                            aria-hidden="true"
                        />
                        <span className="grid gap-1">
                            <span className="text-sm font-medium">
                                {option.title}
                            </span>
                            <span className="text-sm text-muted-foreground">
                                {option.description}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
            <InputError message={error} />
        </fieldset>
    );
}
