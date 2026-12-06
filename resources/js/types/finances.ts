import type { BankAccountType, PayoutMethod } from './profiles';

/**
 * Saldos de un fotógrafo u organizador para el admin (LedgerBalances):
 * pendiente (su evento sigue recibiendo fotos), disponible para el próximo
 * corte, en una liquidación por transferir y pagado.
 */
export type LedgerBalances = {
    pending: number;
    available: number;
    reserved: number;
    paid: number;
};

/** Cómo cuenta una parte del libro (LedgerBalances::state). */
export type LedgerEntryState = 'pending' | 'available' | 'reserved' | 'paid';

/** Cuenta de pago completa, solo para el admin (PayoutAccount::destination). */
export type PayoutDestination = {
    method: PayoutMethod;
    bank: string | null;
    accountType: BankAccountType | null;
    number: string;
    holderName: string;
    /** «CC 1020304050», completo. */
    holderDocument: string;
};

export type PayoutStatus = 'draft' | 'paid';

export type FinancePagination = {
    currentPage: number;
    lastPage: number;
    prevUrl: string | null;
    nextUrl: string | null;
};

/** Por qué se devuelve un pago aprobado (App\Enums\SurplusReason): no pagó su orden, o el retracto. */
export type SurplusReason = 'duplicate' | 'amount' | 'withdrawal';

/**
 * Un pago aprobado que no pagó su orden, para devolverlo a mano
 * (GetSurplusPayments::present, tarea 1.18b).
 */
export type SurplusPayment = {
    id: number;
    reason: SurplusReason;
    /** Lo que la pasarela dice que cobró, en centavos. */
    charged: { cents: number; currency: string };
    /** El medio, como lo dice la pasarela (NEQUI, PSE, CARD...). */
    method: string | null;
    gateway: string;
    /** La transacción en la pasarela: con ella se busca en su panel. */
    transactionId: string | null;
    /** Nuestra referencia del intento. */
    reference: string;
    /** ISO 8601: cuándo se cobró sin pagar la orden. */
    dueAt: string | null;
    refundedAt: string | null;
    refundReference: string | null;
    refundedBy: string | null;
};

/** El evento en Ventas (GetSalesEvents::summary). */
export type SalesEvent = {
    id: number;
    name: string;
    slug: string;
    /** «2026-11-15». */
    date: string;
    city: string;
    organizer: string;
};

/**
 * Las cifras de ventas de un evento (App\Support\EventSales): órdenes
 * pagadas, lo cobrado y cómo se repartió, como el cuadre de Finanzas.
 */
export type EventSalesFigures = {
    orders: number;
    collected: number;
    gateway: number;
    platform: number;
    organizer: number;
    photographers: number;
    unassigned: number;
    /** Pagos repetidos de sus órdenes pagadas que falta devolver. */
    pendingRefunds: number;
};

/** Por qué alguien espera al siguiente corte (RunSettlement::waits). */
export type SettlementWait = 'photographer' | 'organizer' | 'account';

/** Cómo se hizo un corte (App\Enums\SettlementKind). */
export type SettlementKind = 'scheduled' | 'all' | 'event';

/**
 * La vista previa de «Liquidar ahora» (PreviewSettlement, tarea 1.43):
 * quién se liquidaría en este momento y quién espera y por qué.
 */
export type SettlementPreview = {
    people: {
        id: number;
        name: string;
        roles: ('photographer' | 'organizer')[];
        events: { id: number; name: string; amount: number }[];
        amount: number;
        /** Cero para quien espera. */
        transferFee: number;
        transferAmount: number;
        /** Vacío si se le liquida. */
        waits: SettlementWait[];
    }[];
    payouts: number;
    amount: number;
    transferAmount: number;
    waiting: number;
    /** Paquetes sin repartir que el corte reparte antes de liquidar. */
    packagesPending: number;
};

/** Un corte en el historial (GetSettlementRuns::summary, tarea 1.43). */
export type SettlementRunSummary = {
    id: number;
    kind: SettlementKind;
    event: { id: number; name: string } | null;
    cutoffAt: string;
    /** Vacío en el automático. */
    createdBy: string | null;
    payouts: number;
    amount: number;
    waiting: number;
    /** Liquidaciones del corte que se cancelaron después. */
    cancelled: number;
};
