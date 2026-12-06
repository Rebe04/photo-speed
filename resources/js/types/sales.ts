/**
 * Paneles de ventas del fotógrafo y del organizador (tarea 1.17). Una foto
 * cuenta como vendida por cada foto suelta pagada y por cada paquete en
 * cuyo reparto entra (App\Support\PhotoSales). Los montos van en pesos
 * colombianos enteros.
 */

import type { EventPhoto } from '@/types/media';

export type Thumb = { src: string; width: number; height: number };

/** Una foto vendida del fotógrafo (GetPhotographerSoldPhotos). */
export type SoldPhoto = {
    id: number;
    thumb: Thumb;
    /** Nombre del evento. */
    event: string;
    /** Veces que se vendió: suelta o en un paquete. */
    times: number;
    /** ISO 8601. */
    lastSoldAt: string;
    /** En grande, la vista previa con marca de agua (1.30). */
    view: EventPhoto | null;
};

/**
 * Un fotógrafo con sus cifras en un evento. En el ranking (GetEventRanking)
 * solo lleva nombre quien lo mira; el organizador (GetEventSales) ve los
 * nombres pero no lo ganado.
 */
export type PhotographerFigures = {
    position?: number;
    name: string | null;
    isViewer?: boolean;
    uploaded: number;
    sold: number;
    /** null: el organizador que también fotografía su evento no ve lo ganado por los demás. */
    earned?: number | null;
};

/** Pesos enteros. settling: ya entró a un corte y falta la transferencia (1.43). */
export type Balances = {
    pending: number;
    available: number;
    settling: number;
    paid: number;
};
