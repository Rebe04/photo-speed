import { ShieldCheck } from 'lucide-react';
import { selfieTermsUrl } from '@/lib/legal';
import { cn } from '@/lib/utils';

/**
 * Aviso corto junto al botón del selfie (docs/ESPECIFICACION.md §6): los
 * términos dicen que subirlo es aceptar su uso, con cuenta o sin ella, y
 * que un menor lo sube con su padre, madre o acudiente (1.19b). Lo usan
 * «borrar mis datos» (1.11d) y la búsqueda por selfie (1.12b).
 */
export function SelfieNotice({
    purpose,
    termsUrl = selfieTermsUrl(),
    className,
}: {
    /** Para qué se usa, después de «lo usemos para». */
    purpose: string;
    /** Por defecto, el apartado del selfie en los términos de uso (1.19). */
    termsUrl?: string;
    className?: string;
}) {
    return (
        <p
            className={cn(
                'grid grid-cols-[1rem_1fr] gap-x-3 text-xs text-muted-foreground',
                className,
            )}
        >
            <ShieldCheck className="mt-px size-4" aria-hidden />
            <span>
                Al subir tu selfie declaras que eres mayor de edad, o el padre,
                la madre o el acudiente del menor que sale en él, y aceptas que
                lo usemos para {purpose}, según los{' '}
                <a
                    href={termsUrl}
                    target="_blank"
                    rel="noreferrer"
                    className="text-foreground underline underline-offset-2"
                >
                    términos de uso
                </a>
                . No lo guardamos: se procesa en Amazon Web Services, fuera de
                Colombia, y se descarta.
            </span>
        </p>
    );
}
