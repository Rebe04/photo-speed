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

/** Foto del evento para el público: solo vistas previas con marca de agua (App\Support\PublicPhoto). */
export type EventPhoto = {
    id: number;
    alt: string;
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
    /** Página pública del evento (/eventos/{slug}). */
    url: string;
};

/** Resumen de un evento en sus páginas públicas (App\Actions\PublicEvents\GetPublicEvent::summary). */
export type PublicEvent = {
    slug: string;
    name: string;
    sport: string;
    /** Y-m-d */
    date: string;
    /** HH:MM, hora de Colombia. */
    startTime: string | null;
    city: string;
    venue: string;
    cover: Picture | null;
    /** null: el evento no fijó rango de dorsales. */
    bibRange: [number, number] | null;
    /** Cifras de los dorsales si se imprimen con ceros (1.34): el 5 se muestra «005». */
    bibDigits: number | null;
    /** Pesos colombianos enteros. */
    photoPrice: number;
    /** Precio vigente: el de preventa mientras está abierta. */
    packagePrice: number;
    regularPackagePrice: number;
    /**
     * Fotos desde las que se ofrece el paquete (1.40): con menos, se compran
     * sueltas. 1 en la preventa y en el patrocinado.
     */
    packageMinPhotos: number;
    /** La preventa del paquete está abierta. */
    presaleOpen: boolean;
    /**
     * Cierre de la preventa (ISO), solo mientras está abierta. null también
     * con la preventa abierta en la apertura manual sin abrir (1.33).
     */
    presaleEndsAt: string | null;
    /** Las ventas ya abrieron (1.33); antes solo se vende el paquete en preventa. */
    salesOpen: boolean;
    /** Cuándo abren las ventas programadas (ISO); null si ya abrieron o son manuales. */
    salesOpensAt: string | null;
    /** Se puede buscar y ver fotos: ventas abiertas o, antes, con preventa (1.33). */
    showsPhotos: boolean;
    salesEndAt: string | null;
    /** Ya pasó el fin de ventas: las fotos se ven pero no se venden. */
    salesEnded: boolean;
    photoCount: number;
    /**
     * Sin dorsales (1.23) no hay búsqueda por dorsal: se busca con un selfie
     * y el apartado de no identificadas muestra todas las fotos del evento.
     */
    usesBibs: boolean;
    /** Fotos sin dorsal confirmado; sin dorsales, todas las fotos listas. */
    unidentifiedCount: number;
    /** Se ofrece la búsqueda por selfie: hay fotos y el evento conserva sus caras (§6). */
    selfieSearch: boolean;
    /**
     * Patrocinado (§3.6, 1.28): el organizador pagó las fotos. El paquete
     * del dorsal o de la persona se descarga gratis; no hay fotos sueltas ni
     * precios (packagePrice y regularPackagePrice son 0).
     */
    sponsored: boolean;
};

export type Pagination = {
    currentPage: number;
    lastPage: number;
    from: number | null;
    to: number | null;
    total: number;
    prevUrl: string | null;
    nextUrl: string | null;
};

/** Estado de una foto en el pipeline (App\Enums\PhotoStatus). */
export type PhotoStatus =
    | 'uploaded'
    | 'processed'
    | 'ready'
    | 'failed'
    | 'duplicate'
    | 'hidden';

/** Una foto como la ve el admin al ocultarla por un reclamo (GetHiddenPhotos, 1.19b). */
export type ModeratedPhoto = {
    id: number;
    /** null mientras sigue en el pipeline. */
    thumb: { src: string; width: number; height: number } | null;
    name: string;
    status: PhotoStatus;
    event: { name: string; slug: string; date: string };
    photographer: string;
    /** ISO 8601; null si no está oculta o se ocultó antes de la 1.19b. */
    hiddenAt: string | null;
    hiddenBy: string | null;
    reason: string | null;
};
