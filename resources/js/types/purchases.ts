import type { EventPhoto, Picture } from '@/types/media';

/**
 * Una foto comprada (App\Support\PurchasedPhoto): su miniatura sin marca de
 * agua, el enlace que descarga el original y la foto en grande.
 */
export type PurchasedPhoto = {
    id: number;
    /** Hora local de la cámara (America/Bogota), sin zona. */
    takenAt: string | null;
    thumb: { src: string; width: number; height: number };
    downloadUrl: string;
    /**
     * En grande, la vista previa con marca de agua (1.30): verla no cuenta
     * como descarga. Null si la foto todavía no tiene vistas previas.
     */
    view: EventPhoto | null;
};

/**
 * Cómo va un paquete comprado (App\Actions\Purchases\GetPurchase): le
 * siguen llegando fotos o ya está completo.
 */
export type PurchasedPackageState = 'collecting' | 'complete';

export type PurchasedPackage = {
    id: number;
    /** Dorsal del paquete; null en un paquete por selfie. */
    bib: string | null;
    state: PurchasedPackageState;
    photoCount: number;
    /** Cierre de la subida de fotos (ISO, hora de Colombia). */
    uploadClosesAt: string | null;
};

/** Lo comprado en un evento: sus fotos y sus paquetes. */
export type Purchase = {
    photos: PurchasedPhoto[];
    packages: PurchasedPackage[];
};

/**
 * «Descargar todas» en «Mis compras» (GetPurchasedEvent, tarea 2.11): el ZIP
 * con todas las fotos compradas del evento. `status` es null si todavía no
 * se ha pedido uno con estas fotos.
 */
export type PhotoArchive = {
    photoCount: number;
    status: 'pending' | 'ready' | 'failed' | null;
    sizeBytes: number | null;
    requestUrl: string;
    downloadUrl: string | null;
};

/** Un evento en «Mis compras» (App\Actions\Purchases\GetPurchases). */
export type PurchasedEvent = {
    slug: string;
    name: string;
    sport: string;
    /** AAAA-MM-DD */
    date: string;
    city: string;
    cover: Picture | null;
    photoCount: number;
    packageCount: number;
    url: string;
};
