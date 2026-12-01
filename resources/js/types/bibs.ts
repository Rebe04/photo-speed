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
    | 'face-suggested'
    | 'unsuggested'
    | 'without-bib'
    | 'all'
    | 'assigned';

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
    /** Las caras con persona, para asignarles un dorsal (1.35). */
    faces?: PhotoFace[];
};

/** Una cara de la foto y su persona (GetBibReview::photo, 1.35). */
export type PhotoFace = {
    id: number;
    personId: number;
    /** En proporciones de la versión para OCR (0 a 1). */
    bbox: BibBox;
    /** El dorsal que alguien le asignó a la persona, sin ceros. */
    assignedBib: string | null;
    /** El que decidió la identificación por cara, si es firme. */
    personBib: string | null;
    /** En cuántas fotos listas sale la persona. */
    photoCount: number;
};

/** Una persona con su dorsal asignado a mano (apartado «Asignados a mano», 1.35). */
export type BibAssignment = {
    personId: number;
    /** Sin ceros. */
    bib: string;
    assignedBy: string | null;
    /** ISO 8601. */
    assignedAt: string | null;
    photoCount: number;
    /** Su cara más grande, en la versión para OCR (enlace temporal). */
    face: {
        bbox: BibBox;
        width: number | null;
        height: number | null;
        imageUrl: string;
    } | null;
};

export type BibReviewPagination = Pagination;

/** Recorte de una cara sobre la versión para OCR (enlace temporal). */
export type FaceCropView = {
    bbox: BibBox;
    width: number | null;
    height: number | null;
    imageUrl: string;
};

/** El evento en «Personas del dorsal» y «Caras de la persona» (1.37). */
export type PersonEvent = {
    id: number;
    name: string;
    status: EventStatus;
    bibDigits: number | null;
};

/** Una persona en una línea (GetPersonFaces::summary). */
export type PersonSummary = {
    id: number;
    /** Su dorsal (el asignado a mano o el de la cara), sin ceros. */
    bib: string | null;
    assigned: boolean;
    /** Caras en fotos listas. */
    faceCount: number;
    /** El dorsal que se cuenta: el buscado o, si no, el suyo. */
    readBib: string | null;
    /** Sobre cuántas de sus caras se leyó `readBib`. */
    readCount: number;
    /** La que mejor la muestra: primero las de `readBib` leído. */
    face: FaceCropView | null;
};

/** Una cara de la persona, con lo que el OCR leyó encima. */
export type PersonFace = FaceCropView & {
    id: number;
    photoName: string;
    /** Hora de la cámara (ISO 8601). */
    takenAt: string | null;
    /** Números leídos sobre esta cara (por el OCR o a mano), sin ceros. */
    readBibs: string[];
};

/** Props de «Caras de la persona» (GetPersonFaces, 1.37). */
export type PersonFacesProps = {
    event: PersonEvent;
    person: {
        id: number;
        bib: string | null;
        assigned: boolean;
        faceCount: number;
        readCount: number;
        /** Si se separó de otra persona: cuándo, quién y de cuál. */
        splitAt: string | null;
        splitBy: string | null;
        origin: PersonSummary | null;
    };
    /** Las personas que se separaron de esta. */
    splits: PersonSummary[];
    faces: PersonFace[];
    pagination: Pagination;
};

/** Props de «Personas del dorsal» (PersonFacesController::index, 1.37). */
export type BibPeopleProps = {
    event: PersonEvent;
    /** El dorsal buscado, sin ceros; null si no se buscó o no es un número. */
    bib: string | null;
    people: PersonSummary[];
};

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
    /** Solo en el apartado «Asignados a mano». */
    assignments: BibAssignment[];
    pagination: BibReviewPagination;
};
