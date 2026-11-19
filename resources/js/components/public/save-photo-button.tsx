import { Download, ImageDown } from 'lucide-react';
import { useRef, useState, useSyncExternalStore } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

/**
 * Cómo se guarda una foto comprada en este dispositivo (tarea 1.26):
 * - `share`: iPhone con el menú de compartir archivos; ahí está «Guardar
 *   imagen», que la deja en Fotos.
 * - `ios-files`: iPhone sin ese menú; la descarga queda en Archivos.
 * - `download`: lo demás, una descarga normal (en Android sale en la galería).
 */
export type PhotoSaveMode = 'share' | 'ios-files' | 'download';

let detected: PhotoSaveMode | null = null;

function detectMode(): PhotoSaveMode {
    if (detected !== null) {
        return detected;
    }

    const agent = navigator.userAgent;
    const ios =
        /iPad|iPhone|iPod/.test(agent) ||
        (/Macintosh/.test(agent) && navigator.maxTouchPoints > 1);

    if (!ios) {
        detected = 'download';

        return detected;
    }

    let canShareFiles = false;

    try {
        canShareFiles =
            typeof navigator.canShare === 'function' &&
            navigator.canShare({
                files: [new File([''], 'foto.jpg', { type: 'image/jpeg' })],
            });
    } catch {
        canShareFiles = false;
    }

    detected = canShareFiles ? 'share' : 'ios-files';

    return detected;
}

const subscribe = () => () => {};

/** En el servidor no hay dispositivo: se dibuja la descarga normal. */
export function usePhotoSaveMode(): PhotoSaveMode {
    return useSyncExternalStore(subscribe, detectMode, () => 'download');
}

type SavePhotoButtonProps = {
    /** La descarga del servidor, que revisa el acceso y redirige al original. */
    url: string;
    fileName: string;
    /** Para lectores de pantalla, qué foto es: «la foto 1 de 3». */
    label: string;
    mode: PhotoSaveMode;
    className?: string;
};

/**
 * El botón de una foto comprada. En iPhone con el menú de compartir, baja
 * el original y abre ese menú para guardarla en Fotos. Si el teléfono pide
 * otro toque (el menú solo se abre justo después de tocar), el botón queda
 * en «Toca para guardar» con la foto ya bajada. Si algo falla, descarga
 * como siempre.
 */
export function SavePhotoButton({
    url,
    fileName,
    label,
    mode,
    className,
}: SavePhotoButtonProps) {
    const [state, setState] = useState<'idle' | 'loading' | 'ready'>('idle');
    const file = useRef<File | null>(null);
    const buttonClass = cn('h-11 w-full bg-transparent', className);

    if (mode !== 'share') {
        return (
            <Button asChild variant="outline" className={buttonClass}>
                <a href={url} aria-label={`Descargar ${label}`}>
                    <Download aria-hidden />
                    Descargar
                </a>
            </Button>
        );
    }

    const share = async (photo: File) => {
        try {
            await navigator.share({ files: [photo] });
            setState('idle');
        } catch (error) {
            const name = error instanceof DOMException ? error.name : '';

            if (name === 'NotAllowedError') {
                setState('ready');

                return;
            }

            setState('idle');

            if (name !== 'AbortError') {
                window.location.assign(url);
            }
        }
    };

    const save = async () => {
        if (file.current !== null) {
            await share(file.current);

            return;
        }

        setState('loading');

        try {
            const response = await fetch(url, { credentials: 'same-origin' });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const blob = await response.blob();
            file.current = new File([blob], fileName, {
                type: blob.type || 'image/jpeg',
            });
        } catch {
            setState('idle');
            window.location.assign(url);

            return;
        }

        await share(file.current);
    };

    const text =
        state === 'loading'
            ? 'Preparando…'
            : state === 'ready'
              ? 'Toca para guardar'
              : 'Guardar en Fotos';

    return (
        <Button
            type="button"
            variant="outline"
            disabled={state === 'loading'}
            aria-label={`${text} ${label}`}
            className={buttonClass}
            onClick={() => void save()}
        >
            {state === 'loading' ? <Spinner /> : <ImageDown aria-hidden />}
            {text}
        </Button>
    );
}

/** La ayuda bajo las fotos, solo en iPhone. */
export function PhotoSaveHint({
    mode,
    className,
}: {
    mode: PhotoSaveMode;
    className?: string;
}) {
    if (mode === 'download') {
        return null;
    }

    return (
        <p className={cn('text-sm text-muted-foreground', className)}>
            {mode === 'share'
                ? 'Al tocar «Guardar en Fotos», elige «Guardar imagen» y la foto queda en tu galería.'
                : 'En iPhone, las fotos descargadas quedan en la app Archivos, en la carpeta Descargas.'}
        </p>
    );
}
