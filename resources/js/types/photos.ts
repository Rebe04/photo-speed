import type { BibBox } from '@/types/bibs';
import type { Pagination } from '@/types/media';
import type { Thumb } from '@/types/sales';

/** Apartados de «Mis fotos» (App\Enums\PhotographerPhotoFilter). */
export type MyPhotoFilter =
    | 'all'
    | 'identified'
    | 'unidentified'
    | 'processing'
    | 'failed';

/**
 * En qué va la foto: lista con o sin dorsal, en el pipeline o con error.
 * En un evento sin dorsales (1.23) una foto lista es `ready`.
 */
export type MyPhotoState = Exclude<MyPhotoFilter, 'all'> | 'ready';

/** Una foto del fotógrafo (GetPhotographerPhotos::photo). */
export type MyPhoto = {
    id: number;
    /** Nombre del archivo en la cámara. */
    name: string;
    state: MyPhotoState;
    /** ISO 8601 en hora de Colombia; null sin EXIF. */
    takenAt: string | null;
    width: number | null;
    height: number | null;
    /** Sin marca de agua; null mientras se procesa o si no se pudo leer. */
    thumb: Thumb | null;
    /** Versión para OCR (1920 px, sin marca), con enlace temporal. */
    zoomUrl: string | null;
    /** Solo los confirmados. */
    bibs: { id: number; number: string; bbox: BibBox | null }[];
};

/** Props de GetPhotographerPhotos. */
export type MyPhotosProps = {
    /** Donde subió fotos o está aprobado, el más reciente primero. */
    events: { id: number; name: string; date: string }[];
} & (
    | { event: null }
    | {
          event: {
              id: number;
              name: string;
              slug: string;
              date: string;
              /** Puede subir fotos ahora. */
              uploadOpen: boolean;
              /** Sin dorsales no se clasifican por dorsal (1.23). */
              usesBibs: boolean;
          };
          filter: MyPhotoFilter;
          /** Dorsal buscado, normalizado; null sin búsqueda. */
          bib: string | null;
          counts: Record<MyPhotoFilter, number>;
          /** Repetidas que el pipeline descartó. */
          duplicates: number;
          photos: MyPhoto[];
          pagination: Pagination;
      }
);
