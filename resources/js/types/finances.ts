import type { BankAccountType, PayoutMethod } from './profiles';

/**
 * Saldos de un fotógrafo u organizador para el admin (LedgerBalances):
 * pendiente (en retención), disponible para liquidar, reservado en una
 * liquidación preparada y pagado.
 */
export type LedgerBalances = {
    pending: number;
    available: number;
    reserved: number;
    paid: number;
};

/** Cómo cuenta una parte del libro (GetBeneficiaryLedger::state). */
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
