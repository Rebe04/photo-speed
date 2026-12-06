import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Scissors } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { formatCop, formatDateTime } from '@/lib/format';
import { settlementCounts, settlementTitle } from '@/lib/settlements';
import { index as finances } from '@/routes/admin/finances';
import { index, show } from '@/routes/admin/finances/settlements';
import type { FinancePagination, SettlementRunSummary } from '@/types';

type SettlementsProps = {
    runs: SettlementRunSummary[];
    pagination: FinancePagination;
};

/**
 * Historial de cortes (GetSettlementRuns, tarea 1.43): el automático del 15
 * y del último día del mes y cada «Liquidar ahora», el más reciente primero.
 * Cada uno lleva a su resumen por persona y por evento.
 */
export default function Settlements({ runs, pagination }: SettlementsProps) {
    return (
        <>
            <Head title="Cortes" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-2">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Cortes
                    </h1>
                    <p className="max-w-prose text-muted-foreground">
                        Cada corte crea de una vez la liquidación de cada
                        fotógrafo y organizador. El automático corre el 15 y el
                        último día de cada mes a las 8:00 a. m.
                    </p>
                </header>

                {runs.length === 0 ? (
                    <EmptyState
                        icon={Scissors}
                        title="Todavía no hay cortes"
                        description="El primero se hace el 15 o el último día del mes, o con «Liquidar ahora» en Finanzas."
                        actions={
                            <Button asChild variant="outline" className="h-11">
                                <Link href={finances()}>Ir a Finanzas</Link>
                            </Button>
                        }
                    />
                ) : (
                    <ul className="grid gap-3">
                        {runs.map((run) => (
                            <li key={run.id}>
                                <Link
                                    href={show(run.id)}
                                    className="flex items-center gap-4 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:bg-accent"
                                >
                                    <div className="grid min-w-0 flex-1 gap-1">
                                        <p className="truncate font-medium">
                                            {settlementTitle(run)}
                                        </p>
                                        <p className="text-exif text-muted-foreground">
                                            {formatDateTime(run.cutoffAt)}
                                            {run.createdBy &&
                                                ` · ${run.createdBy}`}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {settlementCounts(run)}
                                        </p>
                                    </div>
                                    <p className="text-figure text-xl font-medium">
                                        {formatCop(run.amount)}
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

Settlements.layout = {
    breadcrumbs: [
        { title: 'Finanzas', href: finances() },
        { title: 'Cortes', href: index() },
    ],
};
