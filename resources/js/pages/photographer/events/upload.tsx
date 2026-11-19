import { Head, Link, router } from '@inertiajs/react';
import { m } from 'motion/react';
import { CircleAlert, RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';
import PhotoUploadController from '@/actions/App/Http/Controllers/Photographer/PhotoUploadController';
import { NumberRoll } from '@/components/motion/number-roll';
import { PhotoDropzone } from '@/components/photo-dropzone';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { UploadFileRow } from '@/components/upload-file-row';
import { usePhotoUploadQueue } from '@/hooks/use-photo-upload-queue';
import { formatDeadline, formatMegabytes } from '@/lib/format';
import { duration, ease } from '@/lib/motion';
import type { SkippedCounts } from '@/lib/photo-files';
import { index, show } from '@/routes/photographer/events';
import { index as myPhotos } from '@/routes/photographer/photos';

type UploadPageProps = {
    event: { id: number; slug: string; name: string; eventDate: string };
    window: {
        isOpen: boolean;
        /** Por qué no se puede subir ahora, si está cerrada. */
        closedReason: string | null;
        /** Falta aceptar el compartido del evento (§3.5, 1.27b): se acepta en la página del evento. */
        needsSharedDiscount: boolean;
        /** ISO 8601; último segundo del día límite de subida. */
        closesAt: string | null;
    };
    quota: {
        used: number;
        /** null: sin límite. */
        max: number | null;
    };
    /** Deben coincidir con App\Support\EventPhoto. */
    limits: { maxBytes: number; batchSize: number; mimeTypes: string[] };
    /** Fotos que el fotógrafo ya subió a este evento. */
    uploaded: { name: string; size: number }[];
};

const LEAVE_WARNING =
    'Todavía hay fotos subiendo. Si sales de esta página se detienen.';

function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

/** Lo que se saltó al elegir archivos, en frases cortas. */
function skippedLines(skipped: SkippedCounts, maxBytes: number): string[] {
    return [
        skipped.alreadyUploaded > 0 &&
            `${plural(skipped.alreadyUploaded, 'ya estaba subida', 'ya estaban subidas')}.`,
        skipped.notJpeg > 0 &&
            `${plural(skipped.notJpeg, 'archivo no es JPG', 'archivos no son JPG')} (RAW, vídeo u otros).`,
        skipped.tooLarge > 0 &&
            `${plural(skipped.tooLarge, 'pesa', 'pesan')} más de ${formatMegabytes(maxBytes)}.`,
        skipped.overQuota > 0 &&
            `${plural(skipped.overQuota, 'no cabe', 'no caben')} en tu cupo.`,
    ].filter((line): line is string => typeof line === 'string');
}

/**
 * Subidor de fotos (tarea 1.8): el fotógrafo arrastra la carpeta del evento
 * y las fotos suben directo a Spaces, unas pocas a la vez, con reintentos.
 * Salta las que no son JPG, las que pesan de más y las que ya subió.
 */
export default function PhotographerUploadPage({
    event,
    window: uploadWindow,
    quota,
    limits,
    uploaded,
}: UploadPageProps) {
    const { items, used, add, retry, retryAll } = usePhotoUploadQueue({
        uploadUrlsUrl: PhotoUploadController.uploadUrls.url(event.slug),
        confirmUrl: PhotoUploadController.store.url(event.slug),
        mimeTypes: limits.mimeTypes,
        maxBytes: limits.maxBytes,
        batchSize: limits.batchSize,
        maxPhotos: quota.max,
        used: quota.used,
        uploaded,
    });
    const [skipped, setSkipped] = useState<string[]>([]);

    const done = items.filter((item) => item.status === 'done').length;
    const failed = items.filter((item) => item.status === 'failed').length;
    const pending = items.length - done - failed;
    const room = quota.max === null ? null : quota.max - used - pending;
    const full = room !== null && room <= 0;

    // Avisa antes de cerrar la pestaña o navegar mientras hay subidas.
    useEffect(() => {
        if (pending === 0) {
            return;
        }

        const onBeforeUnload = (unload: BeforeUnloadEvent) => {
            unload.preventDefault();
        };
        window.addEventListener('beforeunload', onBeforeUnload);
        // Los <Link prefetch> también disparan 'before' al pasar el cursor:
        // esos no salen de la página, solo se pregunta en una visita de verdad.
        const removeVisitGuard = router.on(
            'before',
            (visit) =>
                visit.detail.visit.prefetch || window.confirm(LEAVE_WARNING),
        );

        return () => {
            window.removeEventListener('beforeunload', onBeforeUnload);
            removeVisitGuard();
        };
    }, [pending]);

    function onFiles(files: File[]) {
        setSkipped(skippedLines(add(files), limits.maxBytes));
    }

    const hint = [
        `Solo JPG, hasta ${formatMegabytes(limits.maxBytes)} por foto.`,
        uploadWindow.closesAt &&
            `Puedes subir hasta el ${formatDeadline(uploadWindow.closesAt)}.`,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <>
            <Head title={`Subir fotos · ${event.name}`} />

            <div className="flex w-full max-w-3xl flex-col gap-6 p-4 lg:p-6">
                <header>
                    <p className="text-exif text-muted-foreground">
                        {event.name}
                    </p>
                    <h1 className="mt-1 font-display text-3xl font-bold font-stretch-semi-expanded">
                        Subir fotos
                    </h1>
                </header>

                <section className="rounded-lg border bg-card p-4">
                    {quota.max === null ? (
                        <div className="flex items-baseline justify-between text-sm">
                            <p className="text-muted-foreground">
                                Fotos subidas a este evento
                            </p>
                            <p>
                                <NumberRoll value={used} /> · sin límite
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="flex items-baseline justify-between text-sm">
                                <p className="text-muted-foreground">
                                    Cupo en este evento
                                </p>
                                <p>
                                    <NumberRoll value={used} /> de{' '}
                                    <span className="text-figure">
                                        {quota.max}
                                    </span>{' '}
                                    fotos
                                </p>
                            </div>
                            <div
                                className="mt-3 h-1.5 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-label="Cupo usado"
                                aria-valuemin={0}
                                aria-valuemax={quota.max}
                                aria-valuenow={used}
                            >
                                <m.div
                                    className="h-full origin-left bg-foreground"
                                    initial={false}
                                    animate={{
                                        scaleX: Math.min(used / quota.max, 1),
                                    }}
                                    transition={{
                                        duration: duration.fast,
                                        ease: ease.focus,
                                    }}
                                />
                            </div>
                        </>
                    )}
                </section>

                {!uploadWindow.isOpen ? (
                    <StatusNotice
                        tone="warning"
                        title={
                            uploadWindow.needsSharedDiscount
                                ? 'Falta aceptar el descuento compartido'
                                : 'La subida no está abierta'
                        }
                    >
                        {uploadWindow.closedReason}
                        {uploadWindow.needsSharedDiscount && (
                            <>
                                {' '}
                                <Link
                                    href={show(event.slug)}
                                    className="font-medium text-foreground underline underline-offset-4"
                                >
                                    Ir al evento para aceptarlo
                                </Link>
                            </>
                        )}
                    </StatusNotice>
                ) : full && pending === 0 ? (
                    <StatusNotice
                        tone="warning"
                        title="Llegaste al límite de fotos"
                    >
                        El organizador permite hasta {quota.max} fotos por
                        fotógrafo en este evento.
                    </StatusNotice>
                ) : (
                    <PhotoDropzone
                        onFiles={onFiles}
                        accept={limits.mimeTypes}
                        disabled={full}
                        hint={hint}
                    />
                )}

                {skipped.length > 0 && (
                    <StatusNotice
                        tone="warning"
                        title="Algunos archivos no se suben"
                    >
                        <ul className="grid gap-0.5">
                            {skipped.map((line) => (
                                <li key={line}>{line}</li>
                            ))}
                        </ul>
                    </StatusNotice>
                )}

                {items.length > 0 && (
                    <section className="rounded-lg border bg-card">
                        <header className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                            <h2 className="font-medium">
                                <NumberRoll value={done} /> de{' '}
                                <span className="text-figure">
                                    {items.length}
                                </span>{' '}
                                listas
                            </h2>
                            {failed > 0 && (
                                <div className="flex items-center gap-3">
                                    <p className="flex items-center gap-1.5 text-sm text-destructive-foreground">
                                        <CircleAlert
                                            aria-hidden
                                            className="size-4"
                                        />
                                        {failed === 1
                                            ? '1 no se pudo subir'
                                            : `${failed} no se pudieron subir`}
                                    </p>
                                    {failed > 1 && (
                                        <Button
                                            variant="outline"
                                            className="h-11 sm:h-9"
                                            onClick={retryAll}
                                        >
                                            <RotateCcw aria-hidden />
                                            Reintentar todas
                                        </Button>
                                    )}
                                </div>
                            )}
                        </header>
                        <ul className="divide-y">
                            {items.map((item) => (
                                <UploadFileRow
                                    key={item.id}
                                    item={item}
                                    onRetry={retry}
                                />
                            ))}
                        </ul>
                    </section>
                )}

                {items.length > 0 && pending === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Las fotos listas ya están en el evento. Puedes cerrar
                        esta página,{' '}
                        <Link
                            href={myPhotos({ query: { event: event.id } })}
                            className="text-foreground underline underline-offset-4"
                        >
                            ver tus fotos
                        </Link>{' '}
                        o{' '}
                        <Link
                            href={show(event.slug)}
                            className="text-foreground underline underline-offset-4"
                        >
                            volver al evento
                        </Link>
                        .
                    </p>
                )}
            </div>
        </>
    );
}

PhotographerUploadPage.layout = (props: UploadPageProps) => ({
    breadcrumbs: [
        { title: 'Eventos', href: index() },
        { title: props.event.name, href: show(props.event.slug) },
        {
            title: 'Subir fotos',
            href: PhotoUploadController.create(props.event.slug),
        },
    ],
});
