import { router } from '@inertiajs/react';
import { ImageIcon, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import EventCoverController from '@/actions/App/Http/Controllers/Organizer/EventCoverController';
import { FrameCorners } from '@/components/brand/frame-corners';
import InputError from '@/components/input-error';
import { PhotoCredit } from '@/components/photo/photo-credit';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { postJson, putFile, validationMessage } from '@/lib/direct-upload';
import type { UploadTarget } from '@/lib/direct-upload';
import type { CoverStatus } from '@/types/events';
import type { Picture } from '@/types/media';

/** Deben coincidir con App\Support\EventCover. */
const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_BYTES = 20 * 1024 * 1024;
const MIN_WIDTH = 1200;

type CoverPreviewProps = {
    cover: Picture | null;
    status: CoverStatus | null;
    /** Porcentaje de la subida en curso, o null si no se está subiendo. */
    progress?: number | null;
};

/**
 * Portada del evento con sus estados: sin portada, subiendo, procesando,
 * lista o con error. Mientras una nueva se procesa, se ve la anterior.
 */
export function CoverPreview({
    cover,
    status,
    progress = null,
}: CoverPreviewProps) {
    const busy = progress !== null || status === 'processing';

    return (
        <div className="grid gap-3">
            <div className="relative aspect-[3/2] overflow-hidden rounded-lg border bg-muted">
                {cover ? (
                    <ResponsiveImage
                        picture={cover}
                        sizes="(min-width: 768px) 640px, 100vw"
                        className="size-full object-cover"
                    />
                ) : (
                    <div className="flex size-full flex-col items-center justify-center gap-3 text-muted-foreground">
                        <FrameCorners
                            size={8}
                            className="flex size-12 items-center justify-center [&_span]:border-muted-foreground/60"
                        >
                            <ImageIcon aria-hidden className="size-5" />
                        </FrameCorners>
                        <p className="text-sm">Todavía no hay portada</p>
                    </div>
                )}

                {busy && (
                    <div
                        role="status"
                        className="dark absolute inset-0 flex flex-col items-center justify-center gap-3 bg-background/80 text-foreground"
                    >
                        <Spinner />
                        <p className="text-sm">
                            {progress !== null ? (
                                <>
                                    Subiendo la portada…{' '}
                                    <span className="font-mono tabular-nums">
                                        {progress} %
                                    </span>
                                </>
                            ) : (
                                'Procesando la portada…'
                            )}
                        </p>
                    </div>
                )}
            </div>

            {cover && <PhotoCredit credit={cover.credit} />}

            {status === 'failed' && progress === null && (
                <StatusNotice
                    tone="error"
                    title="No pudimos procesar la portada"
                >
                    Usa una foto JPG, PNG o WebP de al menos 1.200 px de ancho.
                </StatusNotice>
            )}
        </div>
    );
}

async function imageWidth(file: File): Promise<number | null> {
    try {
        const bitmap = await createImageBitmap(file);
        const { width } = bitmap;
        bitmap.close();

        return width;
    } catch {
        return null;
    }
}

/**
 * Sube la portada como las fotos: el navegador pide una URL prefirmada,
 * sube directo a Spaces y avisa al servidor, que la procesa en la cola
 * (ProcessEventCover). Antes revisa tipo, peso y ancho para no hacer
 * esperar a nadie por un archivo que no sirve.
 */
export function CoverUploader({
    eventId,
    cover,
    status,
}: {
    eventId: number;
    cover: Picture | null;
    status: CoverStatus | null;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);

    async function upload(file: File) {
        setError(null);

        if (!MIME_TYPES.includes(file.type)) {
            setError('La portada tiene que ser una foto JPG, PNG o WebP.');

            return;
        }

        if (file.size > MAX_BYTES) {
            setError('La portada puede pesar hasta 20 MB.');

            return;
        }

        const width = await imageWidth(file);

        if (width !== null && width < MIN_WIDTH) {
            setError(
                `La foto es muy pequeña (${width} px de ancho). Usa una de al menos 1.200 px.`,
            );

            return;
        }

        setProgress(0);

        try {
            const target = await postJson<UploadTarget>(
                EventCoverController.uploadUrl.url(eventId),
                { content_type: file.type, size: file.size },
            );

            await putFile(target, file, setProgress);

            router.post(
                EventCoverController.store.url(eventId),
                { path: target.path },
                {
                    preserveScroll: true,
                    preserveState: true,
                    onError: (errors) =>
                        setError(errors.cover ?? errors.path ?? null),
                    onFinish: () => setProgress(null),
                },
            );
        } catch (exception) {
            setProgress(null);
            setError(
                validationMessage(exception) ??
                    'No pudimos subir la portada. Revisa tu conexión e inténtalo de nuevo.',
            );
        }
    }

    function onChange(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];
        event.target.value = '';

        if (file) {
            void upload(file);
        }
    }

    const busy = progress !== null || status === 'processing';

    return (
        <div className="grid gap-3">
            <CoverPreview cover={cover} status={status} progress={progress} />

            <input
                ref={input}
                type="file"
                accept={MIME_TYPES.join(',')}
                className="sr-only"
                tabIndex={-1}
                aria-hidden
                onChange={onChange}
            />
            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={() => input.current?.click()}
                    className="h-11 sm:h-9"
                >
                    <Upload aria-hidden />
                    {cover ? 'Cambiar portada' : 'Subir portada'}
                </Button>
                <p className="text-sm text-muted-foreground">
                    JPG, PNG o WebP. Mínimo 1.200 px de ancho, hasta 20 MB.
                </p>
            </div>
            <InputError message={error ?? undefined} />
        </div>
    );
}
