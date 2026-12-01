import { cn } from '@/lib/utils';

/** Recuadro en proporciones de la foto (0 a 1). */
export type FaceBox = {
    left: number;
    top: number;
    width: number;
    height: number;
};

/** Margen alrededor de la cara, en tamaños de la cara: se ve el pelo y la barbilla. */
const FACE_MARGIN = 0.35;

/**
 * Recorte de una cara de la foto: un fondo posicionado, sin guardar ni pedir
 * otra imagen. En la revisión de dorsales (1.35) va sobre la versión para
 * OCR; en «¿Cuál eres tú?» (1.36), sobre la vista previa con marca de agua.
 * La caja toma la proporción del recorte para no deformarla o, con
 * `square`, un recorte cuadrado centrado en la cara.
 */
export function FaceCrop({
    src,
    bbox,
    width,
    height,
    square = false,
    className,
}: {
    src: string | null;
    bbox: FaceBox;
    /** Tamaño de la foto en píxeles, para no deformar el recorte. */
    width: number | null;
    height: number | null;
    square?: boolean;
    className?: string;
}) {
    let left = Math.max(0, bbox.left - bbox.width * FACE_MARGIN);
    let top = Math.max(0, bbox.top - bbox.height * FACE_MARGIN);
    let w = Math.min(1, bbox.left + bbox.width * (1 + FACE_MARGIN)) - left;
    let h = Math.min(1, bbox.top + bbox.height * (1 + FACE_MARGIN)) - top;

    if (square && width && height) {
        // El lado del cuadrado en píxeles, centrado en la cara y sin salirse.
        const side = Math.min(Math.max(w * width, h * height), width, height);
        const centerX = bbox.left + bbox.width / 2;
        const centerY = bbox.top + bbox.height / 2;
        w = side / width;
        h = side / height;
        left = Math.min(Math.max(centerX - w / 2, 0), 1 - w);
        top = Math.min(Math.max(centerY - h / 2, 0), 1 - h);
    }

    const ratio = width && height ? (w * width) / (h * height) : 1;

    return (
        <div
            aria-hidden
            className={cn(
                'shrink-0 overflow-hidden rounded-md bg-muted bg-no-repeat',
                className,
            )}
            style={{
                aspectRatio: ratio,
                backgroundImage: src ? `url("${src}")` : undefined,
                backgroundSize: `${100 / w}% ${100 / h}%`,
                backgroundPosition: `${w < 1 ? (left / (1 - w)) * 100 : 0}% ${h < 1 ? (top / (1 - h)) * 100 : 0}%`,
            }}
        />
    );
}
