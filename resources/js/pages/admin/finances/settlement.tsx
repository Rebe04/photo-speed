import { Head, Link } from '@inertiajs/react';
import { ChevronRight, FileText, Hourglass, Scissors } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatCop, formatDateTime, formatShortDate } from '@/lib/format';
import { settlementCounts, settlementTitle } from '@/lib/settlements';
import { index as finances } from '@/routes/admin/finances';
import { show as beneficiary } from '@/routes/admin/finances/beneficiaries';
import { index, show } from '@/routes/admin/finances/settlements';
import { statement } from '@/routes/admin/payouts';
import { show as eventSales } from '@/routes/admin/sales/events';
import type { PayoutStatus, SettlementRunSummary } from '@/types';

type SettlementProps = {
    run: SettlementRunSummary;
    /** Sus liquidaciones, sin las canceladas; el monto más alto primero. */
    people: {
        id: number;
        beneficiary: { id: number; name: string };
        roles: ('photographer' | 'organizer')[];
        amount: number;
        transferFee: number;
        transferAmount: number;
        status: PayoutStatus;
        paidAt: string | null;
    }[];
    /** La suma de las líneas guardadas al crear cada liquidación. */
    events: {
        id: number;
        name: string;
        photos: number;
        packages: number;
        photographers: number;
        organizer: number;
        amount: number;
    }[];
};

const roleLabels = {
    photographer: 'Fotógrafo',
    organizer: 'Organizador',
} as const;

/**
 * El resumen de un corte (GetSettlementRun, tarea 1.43): por persona, con
 * el estado de su liquidación, y por evento, con las fotos, los paquetes y
 * lo que se les liquidó a sus fotógrafos y a su organizador.
 */
export default function Settlement({ run, people, events }: SettlementProps) {
    return (
        <>
            <Head title={settlementTitle(run)} />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-2">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        {settlementTitle(run)}
                    </h1>
                    <p className="text-muted-foreground">
                        {formatDateTime(run.cutoffAt)}
                        {run.createdBy
                            ? ` · Lo hizo ${run.createdBy}`
                            : ' · Automático'}
                    </p>
                    <p className="text-figure text-2xl font-medium">
                        {formatCop(run.amount)}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {settlementCounts(run)}.
                        {run.waiting > 0 &&
                            ' Quien esperó no estaba verificado o no tenía cuenta de pago: su saldo pasó al siguiente corte.'}
                        {run.cancelled > 0 &&
                            ' Lo de las canceladas volvió al siguiente corte.'}
                    </p>
                </header>

                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">Por persona</h2>
                    {people.length === 0 ? (
                        <EmptyState
                            icon={Scissors}
                            title="Sin liquidaciones"
                            description={
                                run.payouts === 0
                                    ? 'En este corte no había nada que liquidar.'
                                    : 'Todas las liquidaciones de este corte se cancelaron.'
                            }
                        />
                    ) : (
                        <ul className="grid gap-3">
                            {people.map((payout) => (
                                <li
                                    key={payout.id}
                                    className="flex items-stretch gap-2"
                                >
                                    <Link
                                        href={beneficiary(
                                            payout.beneficiary.id,
                                        )}
                                        className="flex min-w-0 flex-1 items-center gap-4 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:bg-accent"
                                    >
                                        <div className="grid min-w-0 flex-1 gap-1">
                                            <p className="truncate font-medium">
                                                {payout.beneficiary.name}
                                            </p>
                                            <p className="text-exif text-muted-foreground">
                                                {payout.roles
                                                    .map(
                                                        (role) =>
                                                            roleLabels[role],
                                                    )
                                                    .join(' y ')}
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
                                        <div className="text-right">
                                            <p className="text-figure text-xl font-medium">
                                                {formatCop(payout.amount)}
                                            </p>
                                            {payout.transferFee > 0 && (
                                                <p className="text-exif text-muted-foreground">
                                                    Recibe{' '}
                                                    {formatCop(
                                                        payout.transferAmount,
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                        <ChevronRight
                                            aria-hidden
                                            className="size-4 shrink-0 text-muted-foreground"
                                        />
                                    </Link>
                                    {/* El mismo resumen que le llegó por correo (1.44). */}
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="h-auto shrink-0 flex-col gap-1 px-3"
                                    >
                                        <a
                                            href={statement.url(payout.id)}
                                            target="_blank"
                                            rel="noopener"
                                            aria-label={`Resumen en PDF de ${payout.beneficiary.name}`}
                                        >
                                            <FileText aria-hidden />
                                            <span className="text-exif">
                                                PDF
                                            </span>
                                        </a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {events.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-lg font-semibold">Por evento</h2>
                        <ul className="grid divide-y rounded-lg border bg-card">
                            {events.map((event) => (
                                <li
                                    key={event.id}
                                    className="flex items-start justify-between gap-4 p-4"
                                >
                                    <div className="grid min-w-0 gap-1">
                                        <Link
                                            href={eventSales(event.id)}
                                            className="truncate font-medium underline-offset-4 hover:underline"
                                        >
                                            {event.name}
                                        </Link>
                                        <p className="text-sm text-muted-foreground">
                                            {[
                                                event.photos > 0 &&
                                                    (event.photos === 1
                                                        ? '1 foto'
                                                        : `${event.photos} fotos`),
                                                event.packages > 0 &&
                                                    (event.packages === 1
                                                        ? '1 paquete'
                                                        : `${event.packages} paquetes`),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                        <p className="text-exif text-muted-foreground">
                                            Fotógrafos{' '}
                                            {formatCop(event.photographers)} ·
                                            Organizador{' '}
                                            {formatCop(event.organizer)}
                                        </p>
                                    </div>
                                    <p className="text-figure font-medium">
                                        {formatCop(event.amount)}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

Settlement.layout = (props: SettlementProps) => ({
    breadcrumbs: [
        { title: 'Finanzas', href: finances() },
        { title: 'Cortes', href: index() },
        { title: settlementTitle(props.run), href: show(props.run.id) },
    ],
});
