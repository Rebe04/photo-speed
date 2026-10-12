import legal from '@/routes/legal';

export type LegalDocumentKey =
    | 'terms'
    | 'privacy'
    | 'photographers'
    | 'organizers';

/** Los cuatro documentos legales (tarea 1.19), en el orden de su menú. */
export const legalDocuments: {
    key: LegalDocumentKey;
    title: string;
    url: () => string;
}[] = [
    { key: 'terms', title: 'Términos de uso', url: () => legal.terms.url() },
    {
        key: 'privacy',
        title: 'Tratamiento de datos',
        url: () => legal.privacy.url(),
    },
    {
        key: 'photographers',
        title: 'Para fotógrafos',
        url: () => legal.photographers.url(),
    },
    {
        key: 'organizers',
        title: 'Para organizadores',
        url: () => legal.organizers.url(),
    },
];

/** El apartado de los términos de uso que explica el selfie (§6). */
export function selfieTermsUrl(): string {
    return `${legal.terms.url()}#selfie`;
}

/** «12 de octubre de 2026» a partir de la versión (AAAA-MM-DD). */
export function formatLegalVersion(version: string): string {
    return new Intl.DateTimeFormat('es-CO', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${version}T00:00:00Z`));
}
