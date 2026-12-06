import { Head, Link } from '@inertiajs/react';
import { ChevronRight, History, Hourglass } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatCop, formatShortDate } from '@/lib/format';
import { index as finances } from '@/routes/admin/finances';
import { show as beneficiary } from '@/routes/admin/finances/beneficiaries';
import { index } from '@/routes/admin/payouts';
import type { FinancePagination, PayoutMethod, PayoutStatus } from '@/types';

type PayoutsProps = {
    payouts: {
        id: number;
        beneficiary: { id: number; name: string };
        amount: number;
        /** El costo de transferencia (1.39). */
        transferFee: number;
        /** Lo que se transfiere. */
        transferAmount: number;
        method: PayoutMethod;
        last4: string;
        reference: string | null;
        status: PayoutStatus;
        createdAt: string | null;
        paidAt: string | null;
    }[];
    pagination: FinancePagination;
};

/**
 * Historial de liquidaciones (GetPayouts, tareas 1.18 y 1.42): primero las
 * que falta transferir, luego las pagadas, la más reciente
 * primero. Cada una lleva al libro de su beneficiario.
 */
export default function Payouts({ payouts, pagination }: PayoutsProps) {
    return (
        <>
            <Head title="Liquidaciones" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-2">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Liquidaciones
                    </h1>
                    <p className="max-w-prose text-muted-foreground">
                        Lo que se les ha transferido a fotógrafos y
                        organizadores, con su referencia.
                    </p>
                </header>

                {payouts.length === 0 ? (
                    <EmptyState
                        icon={History}
                        title="Todavía no hay liquidaciones"
                        description="Se crean en los cortes del 15 y del último día del mes, o con «Liquidar ahora» en Finanzas."
                        actions={
                            <Button asChild variant="outline" className="h-11">
                                <Link href={finances()}>Ir a Finanzas</Link>
                            </Button>
                        }
                    />
                ) : (
                    <ul className="grid gap-3">
                        {payouts.map((payout) => (
                            <li key={payout.id}>
                                <Link
                                    href={beneficiary(payout.beneficiary.id)}
                                    className="flex items-center gap-4 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:bg-accent"
                                >
                                    <div className="grid min-w-0 flex-1 gap-1">
                                        <p className="truncate font-medium">
                                            {payout.beneficiary.name}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {payout.method === 'nequi'
                                                ? 'Nequi'
                                                : 'Cuenta'}{' '}
                                            <span className="text-exif">
                                                •••• {payout.last4}
                                            </span>
                                            {payout.reference &&
                                                ` · Ref. ${payout.reference}`}
                                        </p>
                                        {payout.status === 'draft' ? (
                                            <Badge
                                                variant="outline"
                                                className="gap-1.5"
                                            >
                                                <Hourglass
                                                    aria-hidden
                                                    className="text-warning-foreground"
                                                />
                                                Por transferir
                                            </Badge>
                                        ) : (
                                            payout.paidAt && (
                                                <p className="text-exif text-muted-foreground">
                                                    Pagada el{' '}
                                                    {formatShortDate(
                                                        payout.paidAt,
                                                    )}
                                                </p>
                                            )
                                        )}
                                    </div>
                                    <p className="text-figure text-xl font-medium">
                                        {formatCop(payout.transferAmount)}
                                    </p>
                                    <ChevronRight
                                        aria-hidden
                                        className="size-4 shrink-0 text-muted-foreground"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {pagination.lastPage > 1 && (
                    <nav aria-label="Páginas" className="flex gap-2">
                        {pagination.prevUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                <Link href={pagination.prevUrl}>Anterior</Link>
                            </Button>
                        )}
                        {pagination.nextUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                <Link href={pagination.nextUrl}>Siguiente</Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

Payouts.layout = {
    breadcrumbs: [
        { title: 'Finanzas', href: finances() },
        { title: 'Liquidaciones', href: index() },
    ],
};
