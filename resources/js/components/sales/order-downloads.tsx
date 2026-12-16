import { CircleCheck, TriangleAlert } from 'lucide-react';
import {
    formatCameraTime,
    formatDateTime,
    formatShortDate,
} from '@/lib/format';
import { cn } from '@/lib/utils';

/**
 * Una foto descargada de la orden (App\Actions\Sales\GetAdminOrder):
 * - `buyer`: la bajó el comprador; `at` es la última vez y `count` cuántas.
 * - `staff`: solo la bajó el admin o el organizador para entregarla.
 * - `legacy`: se bajó antes de guardar cada descarga; `at` es la primera.
 */
export type PhotoDownloadStatus = {
    status: 'buyer' | 'staff' | 'legacy';
    at: string;
    count: number;
};

/** La última descarga del comprador, con el dispositivo en categorías. */
export type LastDownload = {
    at: string;
    source: 'photo' | 'archive';
    device: 'phone' | 'tablet' | 'computer' | null;
    os: string | null;
    browser: string | null;
    /** El navegador interno de una app (1.29): ahí puede no guardarse. */
    app: 'facebook' | 'instagram' | 'messenger' | 'tiktok' | null;
};

export type OrderDownloads = {
    last: LastDownload | null;
    /** La primera descarga, si todas son de antes de guardar cada una. */
    legacyFirstAt: string | null;
    /** Fotos que bajó el comprador (sin contar las que entregó el equipo). */
    downloadedPhotos: number;
    /** Por id de foto; una foto sin descargar no está. */
    photos: Record<number, PhotoDownloadStatus>;
};

const devices: Record<NonNullable<LastDownload['device']>, string> = {
    phone: 'Celular',
    tablet: 'Tablet',
    computer: 'Computador',
};

const systems: Record<string, string> = {
    android: 'Android',
    ios: 'iPhone',
    windows: 'Windows',
    macos: 'Mac',
    linux: 'Linux',
};

const browsers: Record<string, string> = {
    chrome: 'Chrome',
    safari: 'Safari',
    firefox: 'Firefox',
    edge: 'Edge',
    samsung: 'Samsung Internet',
    opera: 'Opera',
};

const apps: Record<NonNullable<LastDownload['app']>, string> = {
    facebook: 'Facebook',
    instagram: 'Instagram',
    messenger: 'Messenger',
    tiktok: 'TikTok',
};

/** «Celular · iPhone · Safari», o «Celular · Android · navegador de Instagram». */
export function describeDevice(download: LastDownload): string {
    const parts = [
        download.device ? devices[download.device] : null,
        download.os ? systems[download.os] : null,
        download.app
            ? `navegador de ${apps[download.app]}`
            : download.browser
              ? browsers[download.browser]
              : null,
    ].filter((part): part is string => Boolean(part));

    return parts.length > 0 ? parts.join(' · ') : 'Dispositivo desconocido';
}

/** «4 dic, 7:03 p. m.» */
function shortDateTime(iso: string): string {
    return `${formatShortDate(iso)}, ${formatCameraTime(iso, false)}`;
}

/**
 * La última descarga del comprador, junto a la fecha de pago en la orden
 * del admin: cuándo, cómo y desde qué dispositivo. Desde el navegador de
 * una app avisa que el archivo pudo no guardarse.
 */
export function LastDownloadDetail({
    downloads,
    photoCount,
}: {
    downloads: OrderDownloads;
    /** Las fotos que puede descargar hoy, para «3 de 5». */
    photoCount: number | null;
}) {
    const { last, legacyFirstAt, downloadedPhotos } = downloads;
    const ofTotal =
        photoCount !== null && photoCount > 0
            ? `${downloadedPhotos} de ${photoCount} fotos descargadas`
            : `${downloadedPhotos} ${downloadedPhotos === 1 ? 'foto descargada' : 'fotos descargadas'}`;

    if (last) {
        return (
            <div className="grid gap-1">
                <p>
                    {formatDateTime(last.at)}
                    {last.source === 'archive' ? ', en el ZIP' : ''}
                </p>
                <p className="text-muted-foreground">
                    {describeDevice(last)} · {ofTotal}
                </p>
                {last.app && (
                    <p className="flex gap-1.5 text-warning-foreground">
                        <TriangleAlert
                            aria-hidden
                            className="mt-0.5 size-4 shrink-0"
                        />
                        Descargó desde el navegador de {apps[last.app]}: ahí el
                        archivo puede no quedar guardado en el teléfono.
                    </p>
                )}
            </div>
        );
    }

    if (legacyFirstAt) {
        return (
            <div className="grid gap-1">
                <p>Primera: {formatDateTime(legacyFirstAt)}</p>
                <p className="text-muted-foreground">
                    {ofTotal}. Sin datos de la última ni del dispositivo: se
                    descargó antes de que se guardaran.
                </p>
            </div>
        );
    }

    return <p className="text-muted-foreground">Sin descargas</p>;
}

/** Bajo cada foto de la orden: si el comprador ya la descargó y cuándo. */
export function PhotoDownloadMark({
    download,
    className,
}: {
    download: PhotoDownloadStatus | undefined;
    className?: string;
}) {
    if (!download) {
        return (
            <p className={cn('text-sm text-muted-foreground', className)}>
                Sin descargar
            </p>
        );
    }

    if (download.status === 'staff') {
        return (
            <p className={cn('text-sm text-muted-foreground', className)}>
                La entregó el equipo · {shortDateTime(download.at)}
            </p>
        );
    }

    return (
        <p className={cn('flex items-center gap-1 text-sm', className)}>
            <CircleCheck aria-hidden className="size-4 shrink-0" />
            <span>
                Descargada · {shortDateTime(download.at)}
                {download.count > 1 ? ` · ${download.count} veces` : ''}
            </span>
        </p>
    );
}
