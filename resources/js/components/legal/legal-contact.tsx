import type { LegalPageProps } from '@/types/legal';

/**
 * El correo de contacto del responsable (config('photospeed.legal')). Si
 * todavía no está configurado, el texto lo nombra sin enlace.
 */
export function ContactEmail({ email }: { email: string | null }) {
    if (!email) {
        return <>el correo de contacto de PhotoSpeed</>;
    }

    return (
        <a
            href={`mailto:${email}`}
            className="text-foreground underline underline-offset-4"
        >
            {email}
        </a>
    );
}

/** Los datos del responsable que estén configurados, uno por línea. */
export function OperatorDetails({
    operator,
}: {
    operator: LegalPageProps['operator'];
}) {
    const rows = [
        { label: 'Nombre', value: operator.name ?? 'PhotoSpeed' },
        { label: 'Documento', value: operator.document },
        { label: 'Dirección', value: operator.address },
        { label: 'Correo', value: operator.email },
        { label: 'Teléfono', value: operator.phone },
    ].filter((row) => row.value);

    return (
        <dl className="grid gap-x-6 gap-y-1 rounded-lg border border-border bg-card p-4 text-sm sm:grid-cols-[auto_1fr]">
            {rows.map((row) => (
                <div key={row.label} className="contents">
                    <dt className="text-muted-foreground">{row.label}</dt>
                    <dd className="mb-2 text-foreground sm:mb-0">
                        {row.value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
