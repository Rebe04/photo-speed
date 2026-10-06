/**
 * Fotos, créditos y eventos tal como llegan a las páginas. Los usan las
 * páginas reales y las de muestra de /styleguide (app/Support/Demo/DemoData.php).
 */

export type Credit = {
    author: string;
    authorUrl?: string;
    platform?: string;
    platformUrl?: string;
};

/** Imagen con srcset; width/height son los del original (para la proporción). */
export type Picture = {
    src: string;
    srcSet: string;
    width: number;
    height: number;
    maxWidth: number;
    alt: string;
    credit: Credit;
    sport?: string;
};

export type Exif = {
    aperture: string | null;
    shutter: string | null;
    iso: number | null;
    focalLength: string | null;
    camera: string | null;
    lens: string | null;
    /** Hora local de la cámara (America/Bogota), sin zona. */
    takenAt: string | null;
};

/** Punto focal [x, y] en fracción del ancho y el alto. */
export type Focal = [number, number];

/** Recuadro dentro de una foto, en fracciones: [izquierda, arriba, ancho, alto]. */
export type BibBox = [number, number, number, number];

export type EventPhoto = {
    id: string;
    alt: string;
    bibs: string[];
    exif: Exif;
    image: Picture;
};

export type EventSummary = {
    slug: string;
    name: string;
    sport: string;
    date: string;
    city: string;
    photoCount: number;
    cover: Picture | null;
    focal: Focal;
    /** Página pública del evento; null si no tiene (eventos de ejemplo). */
    url: string | null;
    /** false: evento de ejemplo de la demo; lleva la etiqueta «Ejemplo». */
    available: boolean;
};

export type DemoEvent = {
    slug: string;
    name: string;
    sport: string;
    date: string;
    city: string;
    distances: string[];
    photographers: string[];
    bibRange: [number, number];
    photoPrice: number;
    packagePrice: number;
    faceSearchEnabled: boolean;
    photoCount: number;
    cover: Picture;
    coverFocal: Focal;
};
