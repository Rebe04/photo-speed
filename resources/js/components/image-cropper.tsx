import ReactCrop from 'react-image-crop';
import type { PercentCrop } from 'react-image-crop';
import 'react-image-crop/dist/ReactCrop.css';
import { cn } from '@/lib/utils';

/** Recuadro en fracciones de la foto: [izquierda, arriba, ancho, alto]. */
export type CropBox = [number, number, number, number];

/**
 * El recorte más grande con esa proporción (ancho / alto), centrado. Igual
 * que App\Support\HomeImages::defaultCrop.
 */
export function defaultCropBox(
    aspect: number,
    width: number,
    height: number,
): CropBox {
    if (width / height > aspect) {
        const fraction = (height * aspect) / width;

        return [(1 - fraction) / 2, 0, fraction, 1];
    }

    const fraction = width / aspect / height;

    return [0, (1 - fraction) / 2, 1, fraction];
}

function toPercent(box: CropBox): PercentCrop {
    return {
        unit: '%',
        x: box[0] * 100,
        y: box[1] * 100,
        width: box[2] * 100,
        height: box[3] * 100,
    };
}

function clamp(value: number): number {
    return Math.round(Math.min(1, Math.max(0, value)) * 10000) / 10000;
}

function toBox(crop: PercentCrop): CropBox {
    return [
        clamp(crop.x / 100),
        clamp(crop.y / 100),
        clamp(crop.width / 100),
        clamp(crop.height / 100),
    ];
}

/**
 * Recortador de fotos (gestor de contenidos del inicio, 1.24). Con `aspect`
 * el recuadro conserva esa proporción (el hero en 2:3, «Así de rápido» en
 * 1:1); sin ella es libre, para marcar el dorsal. Trabaja en fracciones de
 * la foto, así que no importa el tamaño en pantalla.
 */
export function ImageCropper({
    src,
    alt,
    value,
    onChange,
    aspect,
    className,
}: {
    src: string;
    alt: string;
    /** null: todavía no hay recuadro (se dibuja arrastrando). */
    value: CropBox | null;
    onChange: (box: CropBox) => void;
    aspect?: number;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex justify-center overflow-hidden rounded-md bg-muted',
                className,
            )}
        >
            <ReactCrop
                crop={value ? toPercent(value) : undefined}
                onChange={(_, percent) => {
                    if (percent.width > 0 && percent.height > 0) {
                        onChange(toBox(percent));
                    }
                }}
                aspect={aspect}
                keepSelection
                ruleOfThirds
            >
                <img
                    src={src}
                    alt={alt}
                    className="max-h-[60vh] w-auto select-none"
                    draggable={false}
                />
            </ReactCrop>
        </div>
    );
}
