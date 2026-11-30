import type { EventStatus } from '@/types/events';
import type { Pagination } from '@/types/media';

/** Estado de un dorsal en una foto (App\Enums\BibDetectionStatus). */
export type BibStatus = 'confirmed' | 'suggested' | 'rejected';

/** De dónde salió el dorsal (App\Enums\BibDetectionSource). */
export type BibSource = 'ocr' | 'manual' | 'face';

/** Apartados de la identificación de dorsales (App\Enums\BibReviewFilter). */
export type BibReviewFilter =
    | 'sold-bibs'
    | 'suggested'
    | 'unsuggested'
    | 'without-bib'
    | 'all';

/** Recuadro del dorsal en proporciones de la imagen (0 a 1). */
export type BibBox = {
    left: number;
    top: number;
    width: number;
    height: number;
};

export type PhotoBib = {
    id: number;
    number: string;
    /** Lo que leyó el OCR, con sus ceros (1.34); null a mano, por cara o de antes. */
    detectedText?: string | null;
    status: BibStatus;
    source: BibSource;
    /** Puntos básicos (7100 = 71 %); null si se puso a mano. */
    confidence: number | null;
    bbox: BibBox | null;
    /** Quién lo confirmó, descartó o puso; null si lo dejó así el OCR. */
    reviewedBy: string | null;
    /** Alguien ya compró el paquete de este dorsal; solo en la identificación. */
    sold?: boolean;
};

/** Dorsal con su recuadro sobre la foto; sin estado, es uno confirmado. */
export type BoxedBib = Pick<PhotoBib, 'id' | 'number' | 'bbox'> & {
    status?: BibStatus;
};

/** La foto con sus recuadros y la lupa (BibPhotoThumb). */
export type BibPhotoView = {
    name: string;
    width: number | null;
    height: number | null;
    thumbUrl: string | null;
    zoomUrl: string | null;
    bibs: BoxedBib[];
};

/** Foto por identificar (GetBibReview::photo). */
export type BibReviewPhoto = {
    id: number;
    /** Nombre del archivo en la cámara. */
    name: string;
    photographer: string;
    /** ISO 8601 en hora de Colombia; null sin EXIF. */
    takenAt: string | null;
    width: number | null;
    height: number | null;
    /** Thumb sin marca de agua (400 px de lado corto). */
    thumbUrl: string | null;
    /** Versión para OCR (1920 px, sin marca), con enlace temporal. */
    zoomUrl: string | null;
    /** Revisada sin dorsal visible. */
    withoutBib: boolean;
    bibs: PhotoBib[];
};

export type BibReviewPagination = Pagination;

/** Props de GetBibReview, las mismas para el organizador y el admin. */
export type BibReviewProps = {
    event: {
        id: number;
        name: string;
        status: EventStatus;
        bibMin: number | null;
        bibMax: number | null;
        /** Cifras de los dorsales si se imprimen con ceros (1.34). */
        bibDigits: number | null;
    };
    filter: BibReviewFilter;
    counts: Record<BibReviewFilter, number>;
    photos: BibReviewPhoto[];
    pagination: BibReviewPagination;
};
