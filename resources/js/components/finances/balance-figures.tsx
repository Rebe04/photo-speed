import { CircleCheck, Clock, Hourglass, Wallet } from 'lucide-react';
import { formatCop } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { LedgerBalances } from '@/types';

const figures = [
    {
        key: 'available',
        label: 'Disponible',
        icon: Wallet,
        hint: 'Su evento cerró la subida: entra al próximo corte.',
    },
    {
        key: 'reserved',
        label: 'En liquidación',
        icon: Hourglass,
        hint: 'Liquidado, falta registrar la transferencia.',
    },
    {
        key: 'pending',
        label: 'Pendiente',
        icon: Clock,
        hint: 'Su evento sigue recibiendo fotos.',
    },
    {
        key: 'paid',
        label: 'Pagado',
        icon: CircleCheck,
        hint: 'Ya transferido.',
    },
] as const;

/**
 * Los cuatro saldos del libro para el admin (tarea 1.18). Las cifras van en
 * mono tabular.
 */
export function BalanceFigures({
    balances,
    className,
}: {
    balances: LedgerBalances;
    className?: string;
}) {
    return (
        <dl className={cn('grid grid-cols-2 gap-3 lg:grid-cols-4', className)}>
            {figures.map((figure) => (
                <div key={figure.key} className="rounded-lg border bg-card p-4">
                    <dt className="flex items-center gap-2 text-exif text-muted-foreground">
                        <figure.icon aria-hidden className="size-3.5" />
                        {figure.label}
                    </dt>
                    <dd className="mt-2 text-figure text-xl font-medium sm:text-2xl">
                        {formatCop(balances[figure.key])}
                    </dd>
                    <dd className="mt-1 hidden text-sm text-muted-foreground sm:block">
                        {figure.hint}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
