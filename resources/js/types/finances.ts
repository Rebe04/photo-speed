import type { BankAccountType, PayoutMethod } from './profiles';

/**
 * Saldos de un fotógrafo u organizador para el admin (LedgerBalances):
 * pendiente (en retención), disponible para liquidar, reservado en una
 * liquidación preparada y pagado. Las devoluciones restan.
 */
export type LedgerBalances = {
    pending: number;
    available: number;
    reserved: number;
    paid: number;
};

/**
 * Cómo cuenta una parte del libro (GetBeneficiaryLedger::state). `held`: la
 * comisión del organizador por un paquete que todavía no se reparte; cuenta
 * como pendiente.
 */
export type LedgerEntryState =
    | 'pending'
    | 'held'
    | 'available'
    | 'reserved'
    | 'paid';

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
