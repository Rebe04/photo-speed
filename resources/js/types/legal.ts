/** Lo que el sistema le pasa a cada página legal (GetLegalPageData). */
export type LegalPageProps = {
    /** Fecha desde la que rigen los documentos (AAAA-MM-DD). */
    version: string;
    /** La dirección de la app, sin barra final (APP_URL). */
    appUrl: string;
    /** El responsable del tratamiento; lo que no está configurado llega en null. */
    operator: {
        name: string | null;
        document: string | null;
        address: string | null;
        email: string | null;
        phone: string | null;
    };
    fees: {
        platformBps: number;
        maxOrganizerBps: number;
        minPhotoPrice: number;
        minPackagePrice: number;
        /** Costo de transferencia de cada liquidación, en puntos básicos (1.39). */
        transferFeeBps: number;
        /** Su tope, en pesos. */
        transferFeeCap: number;
    };
    faceDataRetentionDays: number;
    /** Años que se guardan las fotos, desde la fecha del evento. */
    photoRetentionYears: number;
    sessionHours: number;
};
