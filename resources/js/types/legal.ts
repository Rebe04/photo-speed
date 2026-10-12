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
    };
    faceDataRetentionDays: number;
    /** Días desde el cierre de la subida para resolver un paquete sin fotos. */
    emptyPackageDays: number;
    sessionHours: number;
};
