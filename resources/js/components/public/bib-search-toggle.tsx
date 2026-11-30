import { usePage } from '@inertiajs/react';
import { Hash } from 'lucide-react';
import { useState } from 'react';
import { BibSearch } from '@/components/public/bib-search';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * Buscador por dorsal detrás de un botón secundario: el selfie es la acción
 * principal y el cuadro del dorsal aparece al tocar «Buscar por dorsal». Si
 * un dorsal vuelve rechazado por el servidor, abre de una vez con su error.
 */
export function BibSearchToggle({
    action,
    range,
    bibDigits = null,
    label = 'Buscar por dorsal',
    className,
}: {
    /** URL de resultados; el dorsal va como ?dorsal=. */
    action: string;
    /** null: el evento no fijó rango de dorsales. */
    range: [number, number] | null;
    /** Cifras de los dorsales si se imprimen con ceros (1.34). */
    bibDigits?: number | null;
    label?: string;
    className?: string;
}) {
    const serverError = usePage().props.errors?.dorsal ?? null;
    const [open, setOpen] = useState(serverError !== null);

    if (open) {
        return (
            <BibSearch
                autoFocus={serverError === null}
                action={action}
                range={range}
                bibDigits={bibDigits}
                className={className}
            />
        );
    }

    return (
        <Button
            type="button"
            variant="outline"
            size="lg"
            className={cn('h-12 w-full bg-transparent text-base', className)}
            onClick={() => setOpen(true)}
        >
            <Hash />
            {label}
        </Button>
    );
}
