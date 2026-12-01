import { Head, router } from '@inertiajs/react';
import { CircleAlert, RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';
import PhotoUploadController from '@/actions/App/Http/Controllers/Admin/PhotoUploadController';
import { NumberRoll } from '@/components/motion/number-roll';
import { PhotoDropzone } from '@/components/photo-dropzone';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { UploadFileRow } from '@/components/upload-file-row';
import { usePhotoUploadQueue } from '@/hooks/use-photo-upload-queue';
import { formatDeadline, formatMegabytes } from '@/lib/format';
import type { SkippedCounts } from '@/lib/photo-files';
import { index as sales } from '@/routes/admin/sales';
import { show as eventSales } from '@/routes/admin/sales/events';

type Limits = { maxBytes: number; batchSize: number; mimeTypes: string[] };

type SelectedPhotographer = {
    id: number;
    name: string;
    /** Le falta aceptar algo del evento: aceptarlo es suyo. */
    blockedReason: string | null;
    quota: {
        used: number;
        /** null: sin límite. */
        max: number | null;
        /** Lo que queda del cupo del evento patrocinado; null si no lo es. */
        eventLeft: number | null;
        eventFull: string | null;
    };
    /** Fotos que el fotógrafo ya subió a este evento. */
    uploaded: { name: string; size: number }[];
};

type AdminUploadProps = {
    event: { id: number; name: string; eventDate: string };
    /** ISO 8601. */
    uploadClosesAt: string | null;
    uploadClosed: boolean;
    /** Los fotógrafos aprobados del evento. */
    photographers: {
        id: number;
        name: string;
        email: string;
        photos: number;
    }[];
    limits: Limits;
    photographer: SelectedPhotographer | null;
};

const LEAVE_WARNING =
    'Todavía hay fotos subiendo. Si sales de esta página se detienen.';

function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

function skippedLines(skipped: SkippedCounts, maxBytes: number): string[] {
    return [
        skipped.alreadyUploaded > 0 &&
            `${plural(skipped.alreadyUploaded, 'ya estaba subida', 'ya estaban subidas')} por el fotógrafo.`,
        skipped.notJpeg > 0 &&
            `${plural(skipped.notJpeg, 'archivo no es JPG', 'archivos no son JPG')}.`,
        skipped.tooLarge > 0 &&
            `${plural(skipped.tooLarge, 'pesa', 'pesan')} más de ${formatMegabytes(maxBytes)}.`,
        skipped.overQuota > 0 &&
            `${plural(skipped.overQuota, 'no cabe', 'no caben')} en su cupo.`,
    ].filter((line): line is string => typeof line === 'string');
}

/**
 * Subir fotos a nombre de un fotógrafo del evento (tarea 1.38), solo el
 * superadmin: para unas fotos que el fotógrafo no subió. La misma subida
 * directa del fotógrafo, sin la ventana de subida. Las fotos quedan suyas:
 * cuentan en su cupo y gana por sus ventas.
 */
export default function AdminPhotoUpload({
    event,
    uploadClosesAt,
    uploadClosed,
    photographers,
    limits,
    photographer,
}: AdminUploadProps) {
    function choose(id: string) {
        router.get(
            PhotoUploadController.create.url(event.id, {
                query: { photographer: id },
            }),
            {},
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={`Subir fotos · ${event.name}`} />

            <div className="flex w-full max-w-3xl flex-col gap-6 p-4 lg:p-6">
                <header>
                    <p className="text-exif text-muted-foreground">
                        {event.name}
                    </p>
                    <h1 className="mt-1 font-display text-3xl font-bold font-stretch-semi-expanded">
                        Subir fotos por un fotógrafo
                    </h1>
                </header>

                <StatusNotice tone="warning" title="Solo para casos puntuales">
                    Las fotos quedan a nombre del fotógrafo que elijas: cuentan
                    en su cupo, salen en sus fotos y él gana por sus ventas.
                    {uploadClosesAt &&
                        (uploadClosed
                            ? ` La subida del evento cerró el ${formatDeadline(uploadClosesAt)}; aquí se sube igual. Los paquetes ya repartidos no cambian su reparto.`
                            : ` La subida del evento sigue abierta hasta el ${formatDeadline(uploadClosesAt)}.`)}
                </StatusNotice>

                {photographers.length === 0 ? (
                    <StatusNotice
                        tone="warning"
                        title="El evento no tiene fotógrafos aprobados"
                    />
                ) : (
                    <div className="grid max-w-md gap-2">
                        <Label htmlFor="upload-photographer">Fotógrafo</Label>
                        <Select
                            value={photographer ? String(photographer.id) : ''}
                            onValueChange={choose}
                        >
                            <SelectTrigger
                                id="upload-photographer"
                                className="h-11 w-full sm:h-9"
                            >
                                <SelectValue placeholder="Elige el fotógrafo" />
                            </SelectTrigger>
                            <SelectContent>
                                {photographers.map((option) => (
                                    <SelectItem
                                        key={option.id}
                                        value={String(option.id)}
                                    >
                                        {option.name} ·{' '}
                                        {plural(option.photos, 'foto', 'fotos')}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}

                {photographer && (
                    <PhotographerUploader
                        // Una cola por fotógrafo: sus URLs y su cupo.
                        key={photographer.id}
                        eventId={event.id}
                        photographer={photographer}
                        limits={limits}
                    />
                )}
            </div>
        </>
    );
}

function PhotographerUploader({
    eventId,
    photographer,
    limits,
}: {
    eventId: number;
    photographer: SelectedPhotographer;
    limits: Limits;
}) {
    const { quota } = photographer;
    // En el patrocinado, el tope es también lo que le queda al evento (1.28).
    const eventCap =
        quota.eventLeft === null ? null : quota.used + quota.eventLeft;
    const maxPhotos =
        eventCap === null
            ? quota.max
            : quota.max === null
              ? eventCap
              : Math.min(quota.max, eventCap);
    const eventBound =
        eventCap !== null && (quota.max === null || eventCap < quota.max);
    const urlArgs = { event: eventId, photographer: photographer.id };
    const { items, used, add, retry, retryAll } = usePhotoUploadQueue({
        uploadUrlsUrl: PhotoUploadController.uploadUrls.url(urlArgs),
        confirmUrl: PhotoUploadController.store.url(urlArgs),
        mimeTypes: limits.mimeTypes,
        maxBytes: limits.maxBytes,
        batchSize: limits.batchSize,
        maxPhotos,
        used: quota.used,
        uploaded: photographer.uploaded,
    });
    const [skipped, setSkipped] = useState<string[]>([]);

    const done = items.filter((item) => item.status === 'done').length;
    const failed = items.filter((item) => item.status === 'failed').length;
    const pending = items.length - done - failed;
    const room = maxPhotos === null ? null : maxPhotos - used - pending;
    const full = room !== null && room <= 0;

    // Avisa antes de cerrar la pestaña, navegar o cambiar de fotógrafo
    // mientras hay subidas.
    useEffect(() => {
        if (pending === 0) {
            return;
        }

        const onBeforeUnload = (unload: BeforeUnloadEvent) => {
            unload.preventDefault();
        };
        window.addEventListener('beforeunload', onBeforeUnload);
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

    return (
        <>
            <p className="text-sm text-muted-foreground">
                {photographer.name} lleva <NumberRoll value={used} />{' '}
                {used === 1 ? 'foto subida' : 'fotos subidas'}
                {quota.max !== null && ` de un cupo de ${quota.max}`}
                {quota.eventLeft !== null &&
                    `; al evento patrocinado le ${quota.eventLeft === 1 ? 'queda 1 foto' : `quedan ${quota.eventLeft.toLocaleString('es-CO')} fotos`}`}
                .
            </p>

            {photographer.blockedReason ? (
                <StatusNotice
                    tone="warning"
                    title="No se le pueden subir fotos"
                >
                    {photographer.blockedReason}
                </StatusNotice>
            ) : full && pending === 0 ? (
                <StatusNotice
                    tone="warning"
                    title={
                        eventBound
                            ? 'El evento llegó a su cupo'
                            : 'El fotógrafo llegó a su límite'
                    }
                >
                    {eventBound
                        ? (quota.eventFull ??
                          'El evento llegó al total de fotos que pagó el organizador.')
                        : `El organizador permite hasta ${quota.max} fotos por fotógrafo en este evento.`}
                </StatusNotice>
            ) : (
                <PhotoDropzone
                    onFiles={(files) =>
                        setSkipped(skippedLines(add(files), limits.maxBytes))
                    }
                    accept={limits.mimeTypes}
                    disabled={full}
                    hint={`Solo JPG, hasta ${formatMegabytes(limits.maxBytes)} por foto. Quedan a nombre de ${photographer.name}.`}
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
                            <span className="text-figure">{items.length}</span>{' '}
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

            {items.length > 0 && pending === 0 && done > 0 && (
                <p className="text-sm text-muted-foreground">
                    Las fotos listas ya están en el evento. Salen en la búsqueda
                    en unos minutos, cuando terminan de procesarse sus dorsales
                    y sus caras.
                </p>
            )}
        </>
    );
}

AdminPhotoUpload.layout = (props: AdminUploadProps) => ({
    breadcrumbs: [
        { title: 'Ventas', href: sales() },
        { title: props.event.name, href: eventSales(props.event.id) },
        {
            title: 'Subir fotos',
            href: PhotoUploadController.create(props.event.id),
        },
    ],
});
