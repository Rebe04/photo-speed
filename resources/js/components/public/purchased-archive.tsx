import { router, usePoll } from '@inertiajs/react';
import { CircleAlert, Download, LoaderCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { formatMegabytes } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { PhotoArchive } from '@/types/purchases';

const POLL_MS = 5000;

/**
 * «Descargar todas» en «Mis compras» (tarea 2.11): pide el ZIP con todas las
 * fotos compradas del evento, que se arma en la cola. Mientras se arma, la
 * página se actualiza sola (y llega un correo cuando está listo); listo, el
 * botón lo descarga. Bajarlo cuenta como descargar cada foto (retracto).
 */
export function PurchasedArchive({
    archive,
    poll = true,
    className,
}: {
    archive: PhotoArchive;
    /** Sin actualizarse sola (en /styleguide). */
    poll?: boolean;
    className?: string;
}) {
    const [requesting, setRequesting] = useState(false);
    const pending = archive.status === 'pending';
    const { start, stop } = usePoll(
        POLL_MS,
        { only: ['archive'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (poll && pending) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [poll, pending, start, stop]);

    const label = `${archive.photoCount} fotos`;

    return (
        <div className={cn('flex flex-col gap-2', className)}>
            {archive.status === 'ready' && archive.downloadUrl ? (
                <>
                    <Button asChild size="lg" className="h-12 text-base">
                        <a href={archive.downloadUrl}>
                            <Download />
                            Descargar ZIP · {label}
                            {archive.sizeBytes !== null &&
                                ` · ${formatMegabytes(archive.sizeBytes)}`}
                        </a>
                    </Button>
                    <p className="text-sm text-muted-foreground">
                        En iPhone el ZIP se guarda en la app Archivos. Para la
                        galería, usa «Guardar en Fotos» en cada foto.
                    </p>
                </>
            ) : pending ? (
                <>
                    <Button size="lg" className="h-12 text-base" disabled>
                        <LoaderCircle className="animate-spin" />
                        Preparando tu ZIP…
                    </Button>
                    <p className="text-sm text-muted-foreground" role="status">
                        Puede tardar unos minutos. Te avisamos por correo cuando
                        esté listo, así que puedes cerrar esta página.
                    </p>
                </>
            ) : (
                <>
                    <Button
                        type="button"
                        size="lg"
                        variant="outline"
                        className="h-12 bg-transparent text-base"
                        disabled={requesting}
                        onClick={() =>
                            router.post(
                                archive.requestUrl,
                                {},
                                {
                                    preserveScroll: true,
                                    only: ['archive'],
                                    onStart: () => setRequesting(true),
                                    onFinish: () => setRequesting(false),
                                },
                            )
                        }
                    >
                        {requesting ? (
                            <LoaderCircle className="animate-spin" />
                        ) : (
                            <Download />
                        )}
                        Descargar todas ({label})
                    </Button>
                    {archive.status === 'failed' && (
                        <p
                            role="alert"
                            className="flex items-center gap-2 text-sm text-destructive-foreground"
                        >
                            <CircleAlert
                                aria-hidden
                                className="size-4 shrink-0"
                            />
                            No pudimos preparar el ZIP. Intenta otra vez.
                        </p>
                    )}
                </>
            )}
        </div>
    );
}
