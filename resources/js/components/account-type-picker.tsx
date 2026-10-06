import { Camera, Search } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import InputError from '@/components/input-error';

export type AccountType = 'athlete' | 'photographer';

const options: {
    value: AccountType;
    title: string;
    description: string;
    icon: LucideIcon;
}[] = [
    {
        value: 'athlete',
        title: 'Busco mis fotos',
        description: 'Encuentra y compra las fotos de tus carreras.',
        icon: Search,
    },
    {
        value: 'photographer',
        title: 'Soy fotógrafo',
        description: 'Sube tus fotos de eventos y véndelas.',
        icon: Camera,
    },
];

type Props = {
    defaultValue: AccountType;
    error?: string;
};

export default function AccountTypePicker({ defaultValue, error }: Props) {
    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm leading-none font-medium">
                ¿Cómo vas a usar PhotoSpeed?
            </legend>
            <div className="grid gap-3 sm:grid-cols-2">
                {options.map(({ value, title, description, icon: Icon }) => (
                    <label
                        key={value}
                        className="flex cursor-pointer items-start gap-3 rounded-lg border p-4 transition-colors has-checked:border-primary has-checked:bg-accent has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                    >
                        <input
                            type="radio"
                            name="account_type"
                            value={value}
                            defaultChecked={value === defaultValue}
                            required
                            className="sr-only"
                        />
                        <Icon
                            className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span className="grid gap-1">
                            <span className="text-sm font-medium">{title}</span>
                            <span className="text-sm text-muted-foreground">
                                {description}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
            <InputError message={error} />
        </fieldset>
    );
}
