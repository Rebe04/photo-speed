/** Teléfono y documento del usuario (GetIdentityFormData). */
export type Identity = {
    phone: string | null;
    documentType: DocumentType | null;
    documentNumber: string | null;
    /** Ya verificado: el documento no se puede cambiar. */
    locked: boolean;
};

export type DocumentType = 'cc' | 'ce' | 'ppt' | 'passport';

export type PayoutMethod = 'bank_transfer' | 'nequi';

export type BankAccountType = 'savings' | 'checking';

/** Cuenta de pago enmascarada (PayoutAccount::summary()). */
export type PayoutAccountSummary = {
    method: PayoutMethod;
    bank: string | null;
    accountType: BankAccountType | null;
    last4: string;
    holderName: string;
    holderDocument: string;
    updatedAt: string | null;
};

export type OrganizerProfileStatus = 'pending' | 'approved' | 'rejected';
