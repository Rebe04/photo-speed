import type { Picture } from '@/types/media';

/** Ciclo de vida del evento (App\Enums\EventStatus). */
export type EventStatus = 'draft' | 'published' | 'selling' | 'closed';

/** Estado de la última portada subida (App\Enums\CoverStatus). */
export type CoverStatus = 'processing' | 'ready' | 'failed';

export type SportOption = { id: number; name: string };

/** Fila de «Mis eventos» (GetOrganizerEvents). */
export type OrganizerEventSummary = {
    id: number;
    name: string;
    sport: string;
    /** AAAA-MM-DD */
    eventDate: string;
    city: string;
    status: EventStatus;
    cover: Picture | null;
    coverStatus: CoverStatus | null;
};

/** Evento en edición (GetEventFormData::event). */
export type EditableEvent = {
    id: number;
    name: string;
    sportId: number;
    eventDate: string;
    city: string;
    venue: string;
    coverCredit: string | null;
    hasMinors: boolean;
    status: EventStatus;
    publishedAt: string | null;
    cover: Picture | null;
    coverStatus: CoverStatus | null;
    /** Dirección pública; queda fija al publicar. */
    publicUrl: string;
    missingForPublication: ('cover' | 'cover_credit' | 'rules')[];
    can: { publish: boolean; delete: boolean };
};

/** Inscripción de fotógrafos (App\Enums\EnrollmentMode). */
export type EnrollmentMode = 'open' | 'approval';

/** Reglas guardadas de un evento (GetEventRulesFormData). Dinero en pesos, comisiones en puntos básicos. */
export type EventRules = {
    photoPrice: number;
    packagePrice: number;
    organizerFeeBps: number;
    enrollmentMode: EnrollmentMode;
    maxPhotographers: number | null;
    maxPhotosPerPhotographer: number | null;
    /** AAAA-MM-DD; cubre el día entero. */
    uploadDeadline: string;
    salesEndAt: string | null;
    bibMin: number | null;
    bibMax: number | null;
    watermarkText: string | null;
    guidelines: string | null;
};

/** Comisiones que aplican al evento (GetEventRulesFormData). */
export type EventFees = {
    platformFeeBps: number;
    maxOrganizerFeeBps: number;
    /** Publicado, la comisión de la plataforma ya quedó fija. */
    platformFeeLocked: boolean;
};
