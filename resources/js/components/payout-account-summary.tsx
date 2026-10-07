import { Landmark, Smartphone } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { PayoutAccountSummary as Summary } from '@/types';

const accountTypes = { savings: 'Ahorros', checking: 'Corriente' } as const;

/**
 * Cuenta de pago enmascarada. Nunca muestra el número completo: el servidor
 * solo envía los últimos cuatro dígitos.
 */
export function PayoutAccountSummary({
    account,
    className,
}: {
    account: Summary;
    className?: string;
}) {
    const isBank = account.method === 'bank_transfer';
    const Icon = isBank ? Landmark : Smartphone;

    return (
        <div
            className={cn(
                'flex items-start gap-3 rounded-lg border bg-card p-4',
                className,
            )}
        >
            <Icon className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
            <div className="grid min-w-0 gap-1">
                <p className="font-medium">
                    {isBank
                        ? `${account.bank} · ${account.accountType ? accountTypes[account.accountType] : ''}`
                        : 'Nequi'}
                </p>
                <p className="text-exif">
                    <span className="sr-only">Termina en </span>
                    <span aria-hidden="true">•••• </span>
                    {account.last4}
                </p>
                <p className="text-sm text-muted-foreground">
                    A nombre de {account.holderName} ·{' '}
                    <span className="text-exif">{account.holderDocument}</span>
                </p>
            </div>
        </div>
    );
}
