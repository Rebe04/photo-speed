import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/**
 * Casilla para aceptar los documentos legales al crear una cuenta, en el
 * checkout o al pedir el rol de organizador (tarea 1.19). El servidor exige
 * `terms` aceptado y guarda la versión.
 */
export function TermsCheckbox({
    error,
    children,
    id = 'terms',
    className,
}: {
    error?: string;
    /** El texto, con los enlaces a los documentos (TermsLink). */
    children: ReactNode;
    id?: string;
    className?: string;
}) {
    return (
        <div className={cn('grid gap-2', className)}>
            <div className="flex items-start gap-3">
                <Checkbox
                    id={id}
                    name="terms"
                    value="1"
                    required
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                    className="mt-0.5 size-5"
                />
                <Label htmlFor={id} className="leading-snug font-normal">
                    <span>{children}</span>
                </Label>
            </div>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

/**
 * Enlace a un documento legal desde la casilla: abre en otra pestaña para no
 * perder lo que ya se llenó en el formulario.
 */
export function TermsLink({
    href,
    children,
}: {
    href: string;
    children: ReactNode;
}) {
    return (
        <a
            href={href}
            target="_blank"
            rel="noreferrer"
            className="underline underline-offset-4"
        >
            {children}
        </a>
    );
}
