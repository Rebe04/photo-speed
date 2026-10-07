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
    missingForPublication: ('cover' | 'cover_credit')[];
    can: { publish: boolean; delete: boolean };
};
