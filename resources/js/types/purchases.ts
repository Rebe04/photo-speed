import type { Picture } from '@/types/media';

/**
 * Una foto comprada (App\Support\PurchasedPhoto): su miniatura sin marca de
 * agua y el enlace que descarga el original.
 */
export type PurchasedPhoto = {
    id: number;
    /** Hora local de la cámara (America/Bogota), sin zona. */
    takenAt: string | null;
    thumb: { src: string; width: number; height: number };
    downloadUrl: string;
};

/**
 * Cómo va un paquete comprado (App\Actions\Purchases\GetPurchase):
 * le siguen llegando fotos, ya está completo, quedó sin fotos y espera al
 * comprador (1.15b), se devolvió o venció sin resolverse.
 */
export type PurchasedPackageState =
    | 'collecting'
    | 'complete'
    | 'empty'
    | 'refunded'
    | 'expired';

export type PurchasedPackage = {
    id: number;
    /** Dorsal del paquete; null en un paquete por selfie. */
    bib: string | null;
    state: PurchasedPackageState;
    photoCount: number;
    /** Cierre de la subida de fotos (ISO, hora de Colombia). */
    uploadClosesAt: string | null;
    /** Lo que se devuelve, en pesos colombianos enteros. */
    refundAmount: number | null;
    /** La página del paquete sin fotos, mientras se puede resolver. */
    url: string | null;
};

/** Lo comprado en un evento: sus fotos y sus paquetes. */
export type Purchase = {
    photos: PurchasedPhoto[];
    packages: PurchasedPackage[];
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
    /** Tiene un paquete sin fotos que espera al comprador. */
    needsAction: boolean;
    url: string;
};
