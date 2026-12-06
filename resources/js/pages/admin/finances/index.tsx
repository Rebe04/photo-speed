import { Form, Head, Link, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import {
    ChevronRight,
    CircleAlert,
    CircleCheck,
    HandCoins,
    History,
    Undo2,
    Wallet,
} from 'lucide-react';
import type { ReactNode } from 'react';
import PayoutController from '@/actions/App/Http/Controllers/Admin/PayoutController';
import { EmptyState } from '@/components/empty-state';
import { BalanceFigures } from '@/components/finances/balance-figures';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatCop, formatDateTime, formatShortDate } from '@/lib/format';
import { show as beneficiary } from '@/routes/admin/finances/beneficiaries';
import { index } from '@/routes/admin/finances';
import { index as payouts } from '@/routes/admin/payouts';
import { index as refunds } from '@/routes/admin/refunds';
import type { FinancePagination, LedgerBalances } from '@/types';

type FinancesProps = {
    /** El cuadre del libro (GetFinances::book). */
    book: {
        collected: number;
        gateway: number;
        platform: number;
        organizers: number;
        photographers: number;
        unassigned: number;
        /** Cero si cuadra. */
        difference: number;
        /** Órdenes pagadas que OrderPaid todavía no registra en el libro. */
        unrecordedOrders: number;
        /** Órdenes deshechas (retracto, 1.19c) y la comisión de la pasarela que asumió la plataforma. */
        withdrawals: { orders: number; gatewayFees: number };
        /** Retenido de las liquidaciones pagadas por costos de transferencia (1.39). */
        transferFees: number;
    };
    totals: LedgerBalances;
    drafts: {
        id: number;
        amount: number;
        /** Lo que se transfiere: el monto menos el costo de transferencia (1.39). */
        transferAmount: number;
        createdAt: string | null;
        beneficiary: { id: number; name: string };
    }[];
    /** Pagos sobrantes que falta devolver a mano (1.18b). */
    pendingRefunds: number;
    /**
     * Lo que pagaron los organizadores por sus eventos patrocinados (§3.6,
     * 1.28): ingreso de la plataforma, fuera del libro de ventas.
     */
    /** Los paquetes aprobados de los eventos patrocinados (1.28 y 1.28b). */
    sponsored: {
        packages: number;
        photos: number;
        amount: number;
        /** La comisión de la pasarela de los pagados en línea. */
        gatewayFees: number;
        /** Los últimos, con el organizador y su NIT, para facturarlos por fuera. */
        recent: {
            id: number;
            event: string;
            organizer: string;
            nit: string | null;
            photos: number;
            amount: number;
            method: string;
            approvedAt: string | null;
        }[];
    };
    beneficiaries: {
        id: number;
        name: string;
        email: string;
        isPhotographer: boolean;
        isOrganizer: boolean;
        hasPayoutAccount: boolean;
        /** Verificado en cada rol del que tiene partes: si no, no se le liquida. */
        verified: boolean;
        balances: LedgerBalances;
    }[];
    pagination: FinancePagination;
    /** El próximo corte automático de liquidación (1.42). */
    nextCut: string;
    /** «Liquidar ahora» de todos los eventos: solo el superadmin (1.42). */
    canSettle: boolean;
};

/**
 * Finanzas del admin (GetFinances, tareas 1.18 y 1.42): las liquidaciones
 * que falta transferir, los saldos de fotógrafos y organizadores, primero
 * quien tiene más por liquidar, y el cuadre del libro contable.
 */
export default function Finances({
    book,
    totals,
    nextCut,
    canSettle,
    drafts,
    pendingRefunds,
    sponsored,
    beneficiaries,
    pagination,
}: FinancesProps) {
    return (
        <>
            <Head title="Finanzas" />

            <div className="flex w-full max-w-4xl flex-col gap-8 p-4 lg:p-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div className="grid gap-2">
                        <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                            Finanzas
                        </h1>
                        <p className="max-w-prose text-muted-foreground">
                            Lo que ganó cada fotógrafo y organizador, y lo que
                            ya se le pagó. Se liquida el 15 y el último día de
                            cada mes, con lo vendido en los eventos que ya
                            cerraron la subida. Próximo corte:{' '}
                            {formatShortDate(nextCut)}.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            asChild
                            variant="outline"
                            className="h-11 sm:h-9"
                        >
                            <Link href={payouts()}>
                                <History />
                                Liquidaciones
                            </Link>
                        </Button>
                        <Button
                            asChild
                            variant="outline"
                            className="h-11 sm:h-9"
                        >
                            <Link href={refunds()}>
                                <Undo2 />
                                Devoluciones
                            </Link>
                        </Button>
                    </div>
                </header>

                {pendingRefunds > 0 && (
                    <RowLink href={refunds()}>
                        <Undo2
                            aria-hidden
                            className="size-5 shrink-0 text-warning-foreground"
                        />
                        <div className="grid min-w-0 flex-1 gap-1">
                            <p className="font-medium">
                                {pendingRefunds === 1
                                    ? '1 pago por devolver'
                                    : `${pendingRefunds} pagos por devolver`}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                La pasarela los aprobó sin pagar su orden.
                                Devuélvelos y registra la referencia.
                            </p>
                        </div>
                    </RowLink>
                )}

                {canSettle && <SettleNow />}

                {drafts.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="flex items-baseline gap-2 text-lg font-semibold">
                            Por transferir
                            <span className="text-exif text-muted-foreground">
                                {drafts.length}
                            </span>
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Liquidaciones de los cortes: haz la transferencia y
                            registra su referencia.
                        </p>
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {drafts.map((draft) => (
                                <li key={draft.id}>
                                    <RowLink
                                        href={beneficiary(draft.beneficiary.id)}
                                    >
                                        <div className="grid min-w-0 flex-1 gap-1">
                                            <p className="truncate font-medium">
                                                {draft.beneficiary.name}
                                            </p>
                                            {draft.createdAt && (
                                                <p className="text-exif text-muted-foreground">
                                                    Liquidada el{' '}
                                                    {formatShortDate(
                                                        draft.createdAt,
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                        <p className="text-figure text-xl font-medium">
                                            {formatCop(draft.transferAmount)}
                                        </p>
                                    </RowLink>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-label="Saldos de todos" className="grid gap-3">
                    <h2 className="text-lg font-semibold">Saldos</h2>
                    <BalanceFigures balances={totals} />
                </section>

                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">
                        Fotógrafos y organizadores
                    </h2>
                    {beneficiaries.length === 0 ? (
                        <EmptyState
                            icon={Wallet}
                            title="Todavía no hay ventas"
                            description="Cuando se pague la primera orden, aquí vas a ver lo que le toca a cada fotógrafo y organizador."
                        />
                    ) : (
                        <ul className="grid gap-3">
                            {beneficiaries.map((person) => (
                                <li key={person.id}>
                                    <BeneficiaryRow person={person} />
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
                                    <Link href={pagination.prevUrl}>
                                        Anterior
                                    </Link>
                                </Button>
                            )}
                            {pagination.nextUrl && (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11 sm:h-9"
                                >
                                    <Link href={pagination.nextUrl}>
                                        Siguiente
                                    </Link>
                                </Button>
                            )}
                        </nav>
                    )}
                </section>

                <BookSection book={book} />

                {sponsored.packages > 0 && (
                    <SponsoredSection sponsored={sponsored} />
                )}
            </div>
        </>
    );
}

/**
 * Los paquetes prepagados de los eventos patrocinados (1.28 y 1.28b): la
 * plataforma ya cobró, en línea o por fuera, y no entran al cuadre porque
 * sus descargas no tienen partes en el libro. Los últimos, con el NIT del
 * organizador, para facturarlos por fuera de la plataforma.
 */
function SponsoredSection({
    sponsored,
}: {
    sponsored: FinancesProps['sponsored'];
}) {
    return (
        <section className="grid gap-3">
            <h2 className="text-lg font-semibold">Eventos patrocinados</h2>
            <div className="flex flex-wrap items-baseline justify-between gap-3 rounded-lg border bg-card p-4">
                <div className="grid gap-1">
                    <p className="font-medium">Ingreso de la plataforma</p>
                    <p className="text-sm text-muted-foreground">
                        {sponsored.packages === 1
                            ? '1 paquete'
                            : `${sponsored.packages.toLocaleString('es-CO')} paquetes`}{' '}
                        · {sponsored.photos.toLocaleString('es-CO')} fotos. No
                        entra al cuadre de las ventas: no sale de una orden.
                        {sponsored.gatewayFees > 0 &&
                            ` La pasarela cobró ${formatCop(sponsored.gatewayFees)} de los pagados en línea.`}
                    </p>
                </div>
                <p className="text-figure text-xl font-medium">
                    {formatCop(sponsored.amount)}
                </p>
            </div>

            {sponsored.recent.length > 0 && (
                <div className="grid gap-2">
                    <h3 className="text-sm font-medium">
                        Paquetes pagados, para facturar
                    </h3>
                    <ul className="divide-y rounded-lg border bg-card text-sm">
                        {sponsored.recent.map((item) => (
                            <li
                                key={item.id}
                                className="flex flex-wrap items-start justify-between gap-3 p-3"
                            >
                                <div className="grid min-w-0 gap-0.5">
                                    <p className="font-medium break-words">
                                        {item.organizer}
                                        {item.nit && (
                                            <span className="text-exif text-muted-foreground">
                                                {' '}
                                                · NIT {item.nit}
                                            </span>
                                        )}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {item.event} ·{' '}
                                        {item.photos.toLocaleString('es-CO')}{' '}
                                        fotos · {item.method}
                                    </p>
                                    {item.approvedAt && (
                                        <p className="text-exif text-muted-foreground">
                                            {formatDateTime(item.approvedAt)}
                                        </p>
                                    )}
                                </div>
                                <p className="text-figure font-medium">
                                    {formatCop(item.amount)}
                                </p>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}

function RowLink({
    href,
    children,
}: {
    href: NonNullable<InertiaLinkProps['href']>;
    children: ReactNode;
}) {
    return (
        <Link
            href={href}
            className="flex items-center gap-4 rounded-lg border bg-card p-4 transition-colors duration-(--motion-instant) hover:bg-accent"
        >
            {children}
            <ChevronRight
                aria-hidden
                className="size-4 shrink-0 text-muted-foreground"
            />
        </Link>
    );
}

function BeneficiaryRow({
    person,
}: {
    person: FinancesProps['beneficiaries'][number];
}) {
    const roles = [
        person.isPhotographer && 'Fotógrafo',
        person.isOrganizer && 'Organizador',
    ].filter(Boolean);
    const { available, reserved, pending } = person.balances;

    return (
        <RowLink href={beneficiary(person.id)}>
            <div className="grid min-w-0 flex-1 gap-1">
                <p className="truncate font-medium">{person.name}</p>
                <p className="truncate text-sm text-muted-foreground">
                    {[roles.join(' y '), person.email].join(' · ')}
                </p>
                {(!person.hasPayoutAccount || !person.verified) && (
                    <p className="flex items-center gap-1.5 text-sm text-warning-foreground">
                        <CircleAlert aria-hidden className="size-4 shrink-0" />
                        {[
                            !person.verified && 'Sin verificar',
                            !person.hasPayoutAccount && 'Sin cuenta de pago',
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                )}
            </div>
            <div className="grid justify-items-end gap-0.5 text-right">
                <p className="text-figure text-xl font-medium">
                    {formatCop(available)}
                </p>
                <p className="text-xs text-muted-foreground">disponible</p>
                {(reserved !== 0 || pending !== 0) && (
                    <p className="text-xs text-muted-foreground">
                        {reserved !== 0 && (
                            <>
                                <span className="text-figure">
                                    {formatCop(reserved)}
                                </span>{' '}
                                en liquidación
                            </>
                        )}
                        {reserved !== 0 && pending !== 0 && ' · '}
                        {pending !== 0 && (
                            <>
                                <span className="text-figure">
                                    {formatCop(pending)}
                                </span>{' '}
                                pendiente
                            </>
                        )}
                    </p>
                )}
            </div>
        </RowLink>
    );
}

/**
 * El cuadre: lo cobrado se reparte entre la pasarela y las partes del
 * libro. Una diferencia es un error que hay que revisar.
 */
function BookSection({ book }: { book: FinancesProps['book'] }) {
    const rows = [
        { label: 'Pasarela de pagos', value: book.gateway },
        { label: 'Plataforma', value: book.platform },
        { label: 'Organizadores', value: book.organizers },
        { label: 'Fotógrafos', value: book.photographers },
        {
            label: 'Paquetes sin repartir',
            value: book.unassigned,
            hint: 'Se reparten entre sus fotógrafos al cerrar la subida.',
        },
    ];
    const balanced = book.difference === 0;

    return (
        <section className="grid gap-3">
            <h2 className="text-lg font-semibold">Libro contable</h2>
            <div className="grid gap-4 rounded-lg border bg-card p-4">
                <dl className="grid gap-2">
                    <div className="flex items-baseline justify-between gap-4">
                        <dt className="font-medium">Cobrado</dt>
                        <dd className="text-figure text-lg font-medium">
                            {formatCop(book.collected)}
                        </dd>
                    </div>
                    {rows.map((row) => (
                        <div
                            key={row.label}
                            className="flex items-baseline justify-between gap-4 text-sm"
                        >
                            <dt className="text-muted-foreground">
                                {row.label}
                                {row.hint && (
                                    <span className="block text-xs">
                                        {row.hint}
                                    </span>
                                )}
                            </dt>
                            <dd className="text-figure">
                                {formatCop(row.value)}
                            </dd>
                        </div>
                    ))}
                </dl>
                <p
                    className={
                        balanced
                            ? 'flex items-center gap-2 text-sm text-success-foreground'
                            : 'flex items-center gap-2 text-sm text-destructive-foreground'
                    }
                >
                    {balanced ? (
                        <CircleCheck aria-hidden className="size-4 shrink-0" />
                    ) : (
                        <CircleAlert aria-hidden className="size-4 shrink-0" />
                    )}
                    {balanced ? (
                        'El libro cuadra con lo cobrado.'
                    ) : (
                        <span>
                            El libro no cuadra por{' '}
                            <span className="text-figure">
                                {formatCop(book.difference)}
                            </span>
                            . Hay que revisarlo.
                        </span>
                    )}
                </p>
                {book.withdrawals.orders > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {book.withdrawals.orders === 1
                            ? 'Una orden deshecha (retracto)'
                            : `${book.withdrawals.orders} órdenes deshechas (retracto)`}{' '}
                        no cuentan en lo cobrado. Su comisión de la pasarela,{' '}
                        <span className="text-figure">
                            {formatCop(book.withdrawals.gatewayFees)}
                        </span>
                        , la asumió la plataforma.
                    </p>
                )}
                {book.transferFees > 0 && (
                    <p className="text-sm text-muted-foreground">
                        De lo pagado a fotógrafos y organizadores, la plataforma
                        retuvo{' '}
                        <span className="text-figure">
                            {formatCop(book.transferFees)}
                        </span>{' '}
                        por costos de transferencia.
                    </p>
                )}
                {book.unrecordedOrders > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {book.unrecordedOrders === 1
                            ? 'Una orden pagada todavía no está en el libro: se registra en unos minutos.'
                            : `${book.unrecordedOrders} órdenes pagadas todavía no están en el libro: se registran en unos minutos.`}
                    </p>
                )}
            </div>
        </section>
    );
}

/**
 * «Liquidar ahora» de todos los eventos (RunSettlement, 1.42): el mismo
 * corte que el automático, sin esperar al 15 o al último día del mes.
 */
function SettleNow() {
    const { errors } = usePage().props;

    return (
        <section className="grid gap-3 rounded-lg border bg-card p-4">
            <div className="grid gap-1">
                <h2 className="font-semibold">Liquidar ahora</h2>
                <p className="text-sm text-muted-foreground">
                    Crea ya la liquidación de cada fotógrafo y organizador con
                    lo vendido en los eventos que cerraron la subida, como el
                    corte automático. Después registras cada transferencia.
                </p>
            </div>

            {errors.settlement && (
                <StatusNotice tone="error" title={errors.settlement} />
            )}

            <Dialog>
                <DialogTrigger asChild>
                    <Button className="h-11 justify-self-start sm:h-9">
                        <HandCoins aria-hidden />
                        Liquidar ahora
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>Liquidar todos los eventos ahora</DialogTitle>
                    <DialogDescription>
                        Se crea una liquidación por persona con todo lo que se
                        le debe de los eventos que cerraron la subida, y queda
                        por transferir. Quien no esté verificado o no tenga
                        cuenta de pago espera al siguiente corte. Queda registro
                        de quién lo hizo.
                    </DialogDescription>
                    <Form
                        {...PayoutController.settle.form()}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancelar
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    Liquidar ahora
                                </Button>
                            </DialogFooter>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </section>
    );
}

Finances.layout = {
    breadcrumbs: [{ title: 'Finanzas', href: index() }],
};
