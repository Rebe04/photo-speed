import type { Picture } from '@/types/media';

/** Ciclo de vida del evento (App\Enums\EventStatus). */
export type EventStatus =
    | 'draft'
    | 'published'
    | 'selling'
    | 'closed'
    | 'cancelled';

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
    /** HH:MM, hora de Colombia; null en eventos creados antes de pedirla. */
    startTime: string | null;
    city: string;
    venue: string;
    coverCredit: string | null;
    hasMinors: boolean;
    /** Sin dorsales, el competidor busca sus fotos con un selfie (1.23). */
    usesBibs: boolean;
    /**
     * Patrocinado (§3.6, 1.28): lo activa el superadmin, o el organizador
     * con su primer paquete aprobado en borrador (1.28b).
     */
    sponsored: boolean;
    status: EventStatus;
    publishedAt: string | null;
    cover: Picture | null;
    coverStatus: CoverStatus | null;
    /** Dirección pública; queda fija al publicar. */
    publicUrl: string;
    missingForPublication: (
        | 'start_time'
        | 'cover'
        | 'cover_credit'
        | 'rules'
        | 'prices'
        // El patrocinado necesita un paquete aprobado y ninguno pendiente (1.28b).
        | 'sponsorship'
        | 'sponsorship_pending'
    )[];
    can: { publish: boolean; delete: boolean };
};

/** Inscripción de fotógrafos (App\Enums\EnrollmentMode). */
export type EnrollmentMode = 'open' | 'approval';

/** Reglas guardadas de un evento (GetEventRulesFormData). Dinero en pesos, comisiones en puntos básicos. */
export type EventRules = {
    photoPrice: number;
    packagePrice: number;
    /** null: sin preventa. Abre con la primera foto (1.15c). */
    presalePackagePrice: number | null;
    /** AAAA-MM-DDTHH:MM en hora de Colombia; null: cierra con la subida (1.21). */
    presaleEndsAt: string | null;
    /** Fotos desde las que se vende el paquete (1.40). */
    packageMinPhotos: number;
    organizerFeeBps: number;
    /** El compartido del evento máximo (§3.5, 1.27b); null: sin él. */
    maxSharedDiscountBps: number | null;
    enrollmentMode: EnrollmentMode;
    /** AAAA-MM-DD; null: el día antes del evento. Cubre el día entero. */
    enrollmentDeadline: string | null;
    maxPhotographers: number | null;
    maxPhotosPerPhotographer: number | null;
    /** AAAA-MM-DD. */
    uploadDeadline: string;
    /** HH:MM en hora de Colombia; null: la subida cierra al terminar el día (1.32). */
    uploadDeadlineTime: string | null;
    /** AAAA-MM-DD; null: sin fin de ventas. */
    salesEndAt: string | null;
    /** HH:MM en hora de Colombia; null: las ventas terminan al terminar el día (1.32). */
    salesEndTime: string | null;
    /** Cuándo abren las ventas (1.33). */
    salesOpening: 'immediate' | 'scheduled' | 'manual';
    /** AAAA-MM-DDTHH:MM en hora de Colombia: la apertura programada o en que abrieron. */
    salesStartAt: string | null;
    /** Las ventas ya abrieron: no se cambia cómo. */
    salesOpeningLocked: boolean;
    bibMin: string | null;
    bibMax: number | null;
    watermarkText: string | null;
    guidelines: string | null;
};

/** Comisiones que aplican al evento (GetEventRulesFormData). */
export type EventFees = {
    platformFeeBps: number;
    maxOrganizerFeeBps: number;
    /** Hasta cuánto puede llegar el compartido del evento: no toca la parte de la plataforma. */
    maxSharedDiscountBps: number;
    /** Publicado, la comisión de la plataforma ya quedó fija. */
    platformFeeLocked: boolean;
    /** Precios mínimos del evento (§3.1, Event::minimumPrices()). */
    minimumPrices: { photo: number; package: number };
};

/** Estado de la inscripción de un fotógrafo (App\Enums\EnrollmentStatus). */
export type EnrollmentStatus = 'pending' | 'approved' | 'rejected';

/** Evento en la lista del fotógrafo (GetPhotographerEvents). */
export type PhotographerEventSummary = {
    slug: string;
    name: string;
    sport: string;
    /** AAAA-MM-DD */
    eventDate: string;
    city: string;
    cover: Picture | null;
    enrollmentMode: EnrollmentMode;
    /** ISO 8601, hora de Colombia. */
    enrollmentClosesAt: string;
    isOpen: boolean;
    /** null: sin límite. */
    spotsLeft: number | null;
    /** null: no está inscrito. */
    enrollmentStatus: EnrollmentStatus | null;
    /** Patrocinado (§3.6, 1.28): cobra por fuera, con el organizador. */
    sponsored: boolean;
};
