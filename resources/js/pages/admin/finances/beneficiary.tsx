import { Form, Head, Link } from '@inertiajs/react';
import { CircleAlert, ReceiptText } from 'lucide-react';
import FinanceController from '@/actions/App/Http/Controllers/Admin/FinanceController';
import PayoutController from '@/actions/App/Http/Controllers/Admin/PayoutController';
import { EmptyState } from '@/components/empty-state';
import { BalanceFigures } from '@/components/finances/balance-figures';
import { LedgerStateBadge } from '@/components/finances/ledger-state-badge';
import { PayoutDestination } from '@/components/finances/payout-destination';
import InputError from '@/components/input-error';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCop, formatShortDate, todayInBogota } from '@/lib/format';
import { index as finances } from '@/routes/admin/finances';
import { show as settlement } from '@/routes/admin/finances/settlements';
import type {
    FinancePagination,
    LedgerBalances,
    LedgerEntryState,
    PayoutDestination as Destination,
    PayoutMethod,
} from '@/types';

type BeneficiaryProps = {
    person: {
        id: number;
        name: string;
        email: string;
        phone: string | null;
        /** «CC 1020304050», completo. */
        document: string | null;
        photographerName: string | null;
        organizationName: string | null;
    };
    payoutAccount: (Destination & { updatedAt: string | null }) | null;
    /** Verificado en cada rol del que tiene partes: si no, no se le liquida (§2.2). */
    verified: boolean;
    /** Su propia liquidación la maneja otro admin (PayoutPolicy). */
    canManage: boolean;
    balances: LedgerBalances;
    /** El próximo corte automático (1.42): ahí entra lo disponible. */
    nextCut: string;
    /** Las liquidaciones que falta transferir: un corte puede llegar antes de transferir el anterior. */
    drafts: {
        id: number;
        /** La suma de sus partes. */
        amount: number;
        /** El costo de transferencia (1.39), fijo al crearla. */
        transferFee: number;
        /** Lo que se transfiere: el monto menos ese costo. */
        transferAmount: number;
        createdAt: string | null;
        /** Vacío en el corte automático. */
        createdBy: string | null;
        /** Vacío en las de antes de los cortes. */
        kind: 'scheduled' | 'all' | 'event' | null;
        /** El evento de «Liquidar ahora» de un evento. */
        event: string | null;
        /** El corte que la creó (1.43); vacío en las de antes de los cortes. */
        settlementRunId: number | null;
        /** La cuenta al crearla: a esta se transfiere. */
        destination: Destination;
    }[];
    payouts: {
        id: number;
        amount: number;
        transferFee: number;
        transferAmount: number;
        method: PayoutMethod;
        last4: string;
        reference: string;
        paidAt: string | null;
        paidBy: string | null;
        /** El corte que la creó (1.43). */
        settlementRunId: number | null;
    }[];
    entries: {
        id: number;
        createdAt: string | null;
        event: string;
        orderId: number;
        itemType: 'photo' | 'package';
        role: 'photographer' | 'organizer';
        amount: number;
        state: LedgerEntryState;
        availableAt: string;
        payoutId: number | null;
    }[];
    pagination: FinancePagination;
};

/**
 * El libro de un fotógrafo u organizador (GetBeneficiaryLedger, tareas
 * 1.18 y 1.42): sus saldos y sus liquidaciones. Cada corte crea la
 * liquidación con el monto y la cuenta; después de transferir se registra la
 * referencia y le llega un correo.
 */
export default function Beneficiary({
    person,
    payoutAccount,
    verified,
    canManage,
    balances,
    nextCut,
    drafts,
    payouts,
    entries,
    pagination,
}: BeneficiaryProps) {
    const roles = [
        person.photographerName && `Fotógrafo: ${person.photographerName}`,
        person.organizationName && `Organizador: ${person.organizationName}`,
    ].filter(Boolean);

    return (
        <>
            <Head title={person.name} />

            <div className="flex w-full max-w-4xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-3">
                    <div className="grid gap-1">
                        <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                            {person.name}
                        </h1>
                        {roles.length > 0 && (
                            <p className="text-muted-foreground">
                                {roles.join(' · ')}
                            </p>
                        )}
                    </div>
                    <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                        <dt className="text-muted-foreground">Correo</dt>
                        <dd className="min-w-0 truncate">{person.email}</dd>
                        <dt className="text-muted-foreground">Celular</dt>
                        <dd className="text-exif">
                            {person.phone ?? 'Sin celular'}
                        </dd>
                        <dt className="text-muted-foreground">Documento</dt>
                        <dd className="text-exif">
                            {person.document ?? 'Sin documento'}
                        </dd>
                    </dl>
                </header>

                <section aria-label="Saldos" className="grid gap-3">
                    <BalanceFigures balances={balances} />
                </section>

                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">Liquidación</h2>
                    {!canManage ? (
                        <p className="flex items-start gap-2 rounded-lg border bg-card p-4 text-sm">
                            <CircleAlert
                                aria-hidden
                                className="mt-0.5 size-4 shrink-0 text-warning-foreground"
                            />
                            Es tu propio libro: tus liquidaciones las registra
                            otro admin.
                        </p>
                    ) : (
                        <>
                            {drafts.map((draft) => (
                                <DraftPayout
                                    key={draft.id}
                                    draft={draft}
                                    accountChanged={
                                        payoutAccount !== null &&
                                        (payoutAccount.method !==
                                            draft.destination.method ||
                                            payoutAccount.number !==
                                                draft.destination.number)
                                    }
                                />
                            ))}
                            <NextCut
                                available={balances.available}
                                nextCut={nextCut}
                                account={payoutAccount}
                                verified={verified}
                            />
                        </>
                    )}
                </section>

                {payouts.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-lg font-semibold">
                            Liquidaciones pagadas
                        </h2>
                        <ul className="grid divide-y rounded-lg border bg-card">
                            {payouts.map((payout) => (
                                <li
                                    key={payout.id}
                                    className="flex items-start justify-between gap-4 p-4"
                                >
                                    <div className="grid min-w-0 gap-1">
                                        <p className="text-sm">
                                            {payout.paidAt &&
                                                formatShortDate(
                                                    payout.paidAt,
                                                )}{' '}
                                            ·{' '}
                                            {payout.method === 'nequi'
                                                ? 'Nequi'
                                                : 'Cuenta'}{' '}
                                            <span className="text-exif">
                                                •••• {payout.last4}
                                            </span>
                                        </p>
                                        <p className="truncate text-exif text-muted-foreground">
                                            Ref. {payout.reference}
                                            {payout.paidBy &&
                                                ` · ${payout.paidBy}`}
                                            {payout.settlementRunId && (
                                                <>
                                                    {' · '}
                                                    <Link
                                                        href={settlement(
                                                            payout.settlementRunId,
                                                        )}
                                                        className="underline underline-offset-4"
                                                    >
                                                        Ver el corte
                                                    </Link>
                                                </>
                                            )}
                                        </p>
                                    </div>
                                    <div className="text-right">
                                        <p className="text-figure font-medium">
                                            {formatCop(payout.transferAmount)}
                                        </p>
                                        {payout.transferFee > 0 && (
                                            <p className="text-exif text-muted-foreground">
                                                −{formatCop(payout.transferFee)}{' '}
                                                transferencia
                                            </p>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">Libro</h2>
                    {entries.length === 0 ? (
                        <EmptyState
                            icon={ReceiptText}
                            title="Sin movimientos"
                            description="Cuando venda una foto o un evento suyo tenga ventas, aquí aparece cada parte."
                        />
                    ) : (
                        <ul className="grid divide-y rounded-lg border bg-card">
                            {entries.map((entry) => (
                                <EntryRow key={entry.id} entry={entry} />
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
                                    <Link
                                        href={pagination.prevUrl}
                                        preserveScroll
                                    >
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
                                    <Link
                                        href={pagination.nextUrl}
                                        preserveScroll
                                    >
                                        Siguiente
                                    </Link>
                                </Button>
                            )}
                        </nav>
                    )}
                </section>
            </div>
        </>
    );
}

/**
 * Lo disponible entra al próximo corte (1.42). Sin cuenta de pago o sin
 * verificar, su saldo espera.
 */
function NextCut({
    available,
    nextCut,
    account,
    verified,
}: {
    available: number;
    nextCut: string;
    account: BeneficiaryProps['payoutAccount'];
    verified: boolean;
}) {
    if (account === null || !verified) {
        return (
            <p className="flex items-start gap-2 rounded-lg border bg-card p-4 text-sm">
                <CircleAlert
                    aria-hidden
                    className="mt-0.5 size-4 shrink-0 text-warning-foreground"
                />
                {account === null
                    ? 'Todavía no tiene cuenta de pago. Cuando la registre en su perfil, entra al siguiente corte.'
                    : 'Todavía no está verificado. Su saldo espera hasta que lo verifiques en Verificaciones.'}
            </p>
        );
    }

    return (
        <p className="text-sm text-muted-foreground">
            {available > 0 ? (
                <>
                    <span className="text-figure text-foreground">
                        {formatCop(available)}
                    </span>{' '}
                    disponibles entran al corte del {formatShortDate(nextCut)}.
                </>
            ) : (
                `No tiene saldo disponible. El próximo corte es el ${formatShortDate(nextCut)}.`
            )}
        </p>
    );
}

/** Cómo se creó: en el corte automático o con «Liquidar ahora». */
function draftOrigin(draft: BeneficiaryProps['drafts'][number]): string {
    const by = draft.createdBy ? ` por ${draft.createdBy}` : '';

    switch (draft.kind) {
        case 'scheduled':
            return 'en el corte automático';
        case 'all':
            return `con «Liquidar ahora»${by}`;
        case 'event':
            return `con «Liquidar ahora» de ${draft.event ?? 'un evento'}${by}`;
        default:
            return by.trim();
    }
}

function DraftPayout({
    draft,
    accountChanged,
}: {
    draft: BeneficiaryProps['drafts'][number];
    accountChanged: boolean;
}) {
    return (
        <div className="grid gap-4 rounded-lg border bg-card p-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p className="text-exif text-muted-foreground">
                    Liquidada
                    {draft.createdAt &&
                        ` el ${formatShortDate(draft.createdAt)}`}{' '}
                    {draftOrigin(draft)}
                    {draft.settlementRunId && (
                        <>
                            {' · '}
                            <Link
                                href={settlement(draft.settlementRunId)}
                                className="underline underline-offset-4"
                            >
                                Ver el corte
                            </Link>
                        </>
                    )}
                </p>
                <div className="text-right">
                    <p className="text-exif text-muted-foreground">
                        Transfiere
                    </p>
                    <p className="text-figure text-3xl font-medium">
                        {formatCop(draft.transferAmount)}
                    </p>
                </div>
            </div>

            {draft.transferFee > 0 && (
                <dl className="grid gap-1 text-sm">
                    <div className="flex items-baseline justify-between gap-4">
                        <dt className="text-muted-foreground">
                            Saldo disponible
                        </dt>
                        <dd className="text-figure">
                            {formatCop(draft.amount)}
                        </dd>
                    </div>
                    <div className="flex items-baseline justify-between gap-4">
                        <dt className="text-muted-foreground">
                            Costo de transferencia, para la plataforma
                        </dt>
                        <dd className="text-figure">
                            −{formatCop(draft.transferFee)}
                        </dd>
                    </div>
                </dl>
            )}

            <div className="grid gap-2">
                <p className="text-sm font-medium">Transfiere a</p>
                <PayoutDestination destination={draft.destination} />
                {accountChanged && (
                    <p className="flex items-start gap-2 text-sm text-warning-foreground">
                        <CircleAlert
                            aria-hidden
                            className="mt-0.5 size-4 shrink-0"
                        />
                        Cambió su cuenta de pago después de crear esta
                        liquidación. Si todavía no transfieres, cancélala: entra
                        al siguiente corte con la cuenta nueva.
                    </p>
                )}
            </div>

            <Form
                {...PayoutController.pay.form(draft.id)}
                options={{ preserveScroll: true }}
                className="grid gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="reference">
                                    Referencia de la transferencia
                                </Label>
                                <Input
                                    id="reference"
                                    name="reference"
                                    required
                                    maxLength={100}
                                    autoComplete="off"
                                    aria-invalid={
                                        errors.reference ? true : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                                <InputError message={errors.reference} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="paid_on">
                                    Día de la transferencia
                                </Label>
                                <Input
                                    id="paid_on"
                                    name="paid_on"
                                    type="date"
                                    required
                                    defaultValue={todayInBogota()}
                                    max={todayInBogota()}
                                    aria-invalid={
                                        errors.paid_on ? true : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                                <InputError message={errors.paid_on} />
                            </div>
                        </div>
                        <InputError message={errors.payout} />
                        <Button
                            disabled={processing}
                            className="h-12 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                        >
                            Registrar transferencia
                        </Button>
                    </>
                )}
            </Form>

            <CancelDraftDialog
                draftId={draft.id}
                amount={draft.transferAmount}
            />
        </div>
    );
}

/**
 * Cancelar suelta las partes para otra liquidación: si ya se transfirió y
 * se cancela por error, se pagaría dos veces. Por eso pide confirmación.
 */
function CancelDraftDialog({
    draftId,
    amount,
}: {
    draftId: number;
    amount: number;
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    className="h-11 justify-self-start text-muted-foreground sm:h-9"
                >
                    Cancelar liquidación
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>¿Cancelar esta liquidación?</DialogTitle>
                <DialogDescription>
                    Hazlo solo si todavía no transferiste los{' '}
                    <span className="text-figure">{formatCop(amount)}</span>. Si
                    ya los transferiste, registra la referencia: al cancelarla,
                    ese saldo vuelve a quedar disponible y se pagaría dos veces.
                </DialogDescription>
                <Form
                    {...PayoutController.destroy.form(draftId)}
                    options={{ preserveScroll: true }}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError message={errors.payout} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Volver
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Cancelar liquidación
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

const itemLabels = { photo: 'Foto suelta', package: 'Paquete' } as const;
const roleLabels = {
    photographer: 'como fotógrafo',
    organizer: 'comisión de organizador',
} as const;

function EntryRow({ entry }: { entry: BeneficiaryProps['entries'][number] }) {
    return (
        <li className="flex items-start justify-between gap-4 p-4">
            <div className="grid min-w-0 gap-1">
                <p className="truncate font-medium">{entry.event}</p>
                <p className="text-sm text-muted-foreground">
                    {`${itemLabels[entry.itemType]}, ${roleLabels[entry.role]}`}{' '}
                    · <span className="text-exif">Orden {entry.orderId}</span>
                </p>
                <div className="flex flex-wrap items-center gap-2">
                    <LedgerStateBadge state={entry.state} />
                    {entry.state === 'pending' && (
                        <span className="text-exif text-muted-foreground">
                            Desde el {formatShortDate(entry.availableAt)}
                        </span>
                    )}
                </div>
            </div>
            <div className="grid justify-items-end gap-1 text-right">
                <p className="text-figure font-medium">
                    {formatCop(entry.amount)}
                </p>
                {entry.createdAt && (
                    <p className="text-exif text-muted-foreground">
                        {formatShortDate(entry.createdAt)}
                    </p>
                )}
            </div>
        </li>
    );
}

Beneficiary.layout = (props: BeneficiaryProps) => ({
    breadcrumbs: [
        { title: 'Finanzas', href: finances() },
        {
            title: props.person.name,
            href: FinanceController.show(props.person.id),
        },
    ],
});
