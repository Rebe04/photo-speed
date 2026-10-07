import { Head } from '@inertiajs/react';
import { m } from 'motion/react';
import { CircleAlert, CircleCheck, RotateCcw, Upload } from 'lucide-react';
import { useEffect, useState } from 'react';
import { NumberRoll } from '@/components/motion/number-roll';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { Button } from '@/components/ui/button';
import { duration, ease } from '@/lib/motion';
import { cn } from '@/lib/utils';
import styleguide from '@/routes/styleguide';
import type { Picture } from '@/types/media';

type DemoFile = {
    id: string;
    name: string;
    size: number;
    thumb: Picture;
};

type UploadsProps = {
    demo: boolean;
    event: { slug: string; name: string; date: string };
    quota: { used: number; max: number };
    files: DemoFile[];
};

type Status = 'queued' | 'uploading' | 'done' | 'failed';

type FileState = DemoFile & {
    progress: number;
    status: Status;
    /** La demo hace fallar un archivo una sola vez para mostrar el reintento. */
    retried: boolean;
};

/** Subidas en paralelo, como hará el subidor real (tarea 1.8). */
const PARALLEL = 3;

/** Archivo que falla a mitad de camino en la demo. */
const FAILING_INDEX = 4;

const sizeFormat = new Intl.NumberFormat('es-CO', {
    maximumFractionDigits: 1,
});

function formatSize(bytes: number): string {
    return `${sizeFormat.format(bytes / 1024 / 1024)} MB`;
}

const statusLabel: Record<Status, string> = {
    queued: 'En cola',
    uploading: 'Subiendo',
    done: 'Lista',
    failed: 'No se pudo subir',
};

const barColor: Record<Status, string> = {
    queued: 'bg-foreground',
    uploading: 'bg-foreground',
    done: 'bg-success',
    failed: 'bg-destructive',
};

/** Avanza la simulación un paso: arranca subidas en cola y progresa las activas. */
function tick(current: FileState[]): FileState[] {
    let active = current.filter((item) => item.status === 'uploading').length;

    return current.map((item, index) => {
        if (item.status === 'queued' && active < PARALLEL) {
            active += 1;

            return { ...item, status: 'uploading' };
        }

        if (item.status !== 'uploading') {
            return item;
        }

        if (index === FAILING_INDEX && !item.retried && item.progress > 0.5) {
            return { ...item, status: 'failed' };
        }

        const progress = Math.min(
            item.progress + 0.08 + ((index * 7) % 5) * 0.03,
            1,
        );

        return {
            ...item,
            progress,
            status: progress >= 1 ? 'done' : 'uploading',
        };
    });
}

/**
 * Subidor (demo): simula una cola con 3 subidas en paralelo y una falla con
 * reintento. Cada barra anima scaleX (no width) para no forzar layout.
 */
export default function PhotographerUploads({
    event,
    quota,
    files,
}: UploadsProps) {
    const [items, setItems] = useState<FileState[]>([]);

    const start = () => {
        setItems(
            files.map((file) => ({
                ...file,
                progress: 0,
                status: 'queued',
                retried: false,
            })),
        );
    };

    const retry = (id: string) => {
        setItems((current) =>
            current.map((item) =>
                item.id === id
                    ? { ...item, progress: 0, status: 'queued', retried: true }
                    : item,
            ),
        );
    };

    const pending = items.some(
        (item) => item.status === 'queued' || item.status === 'uploading',
    );

    // Simulación: cada 200 ms avanza la subida de los archivos activos.
    useEffect(() => {
        if (!pending) {
            return;
        }

        const id = window.setInterval(() => setItems(tick), 200);

        return () => window.clearInterval(id);
    }, [pending]);

    const done = items.filter((item) => item.status === 'done').length;
    const failed = items.filter((item) => item.status === 'failed').length;
    const used = quota.used + done;

    return (
        <>
            <Head title="Subir fotos" />

            <div className="flex flex-1 flex-col gap-6 p-4 lg:p-6">
                <header>
                    <p className="text-exif text-muted-foreground">
                        {event.name}
                    </p>
                    <h1 className="mt-1 font-display text-3xl font-bold font-stretch-semi-expanded">
                        Subir fotos
                    </h1>
                </header>

                <section className="rounded-lg border bg-card p-4">
                    <div className="flex items-baseline justify-between text-sm">
                        <p className="text-muted-foreground">
                            Cupo en este evento
                        </p>
                        <p>
                            <NumberRoll value={used} /> de{' '}
                            <span className="text-figure">{quota.max}</span>{' '}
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
                            animate={{ scaleX: used / quota.max }}
                            transition={{
                                duration: duration.fast,
                                ease: ease.focus,
                            }}
                        />
                    </div>
                </section>

                {items.length === 0 ? (
                    <section className="flex flex-col items-center gap-4 rounded-lg border border-dashed p-8 text-center">
                        <Upload
                            aria-hidden
                            className="size-8 text-muted-foreground"
                        />
                        <div>
                            <p className="font-medium">
                                Arrastra aquí la carpeta del evento
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Subimos las fotos directo a nuestro
                                almacenamiento y leemos los dorsales por ti.
                            </p>
                        </div>
                        <Button size="lg" className="h-11" onClick={start}>
                            Probar con {files.length} fotos de ejemplo
                        </Button>
                    </section>
                ) : (
                    <section className="rounded-lg border bg-card">
                        <header className="flex items-center justify-between gap-3 border-b p-4">
                            <h2 className="font-medium">
                                <NumberRoll value={done} /> de{' '}
                                <span className="text-figure">
                                    {items.length}
                                </span>{' '}
                                listas
                            </h2>
                            {failed > 0 && (
                                <p className="flex items-center gap-1.5 text-sm text-destructive-foreground">
                                    <CircleAlert
                                        aria-hidden
                                        className="size-4"
                                    />
                                    {failed === 1
                                        ? '1 no se pudo subir'
                                        : `${failed} no se pudieron subir`}
                                </p>
                            )}
                        </header>
                        <ul className="divide-y">
                            {items.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center gap-3 p-3 sm:px-4"
                                >
                                    <ResponsiveImage
                                        picture={item.thumb}
                                        sizes="40px"
                                        className="aspect-[2/3] w-10 shrink-0 rounded-sm object-cover"
                                    />
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-baseline justify-between gap-2 text-sm">
                                            <p className="truncate text-figure">
                                                {item.name}
                                            </p>
                                            <p
                                                className={cn(
                                                    'shrink-0 text-xs',
                                                    item.status === 'failed'
                                                        ? 'text-destructive-foreground'
                                                        : 'text-muted-foreground',
                                                )}
                                            >
                                                {item.status === 'uploading'
                                                    ? `${Math.round(item.progress * 100)} %`
                                                    : statusLabel[item.status]}
                                            </p>
                                        </div>
                                        <div
                                            className="mt-2 h-1 overflow-hidden rounded-full bg-muted"
                                            role="progressbar"
                                            aria-label={`Progreso de ${item.name}`}
                                            aria-valuemin={0}
                                            aria-valuemax={100}
                                            aria-valuenow={Math.round(
                                                item.progress * 100,
                                            )}
                                        >
                                            <m.div
                                                className={cn(
                                                    'h-full origin-left',
                                                    barColor[item.status],
                                                )}
                                                initial={false}
                                                animate={{
                                                    scaleX: item.progress,
                                                }}
                                                transition={{
                                                    duration: duration.fast,
                                                    ease: 'linear',
                                                }}
                                            />
                                        </div>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {formatSize(item.size)}
                                        </p>
                                    </div>
                                    {item.status === 'done' && (
                                        <CircleCheck
                                            aria-label="Lista"
                                            className="size-5 shrink-0 text-success-foreground"
                                        />
                                    )}
                                    {item.status === 'failed' && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-11 shrink-0"
                                            aria-label={`Reintentar ${item.name}`}
                                            onClick={() => retry(item.id)}
                                        >
                                            <RotateCcw />
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

PhotographerUploads.layout = {
    breadcrumbs: [
        { title: 'Mis ventas', href: styleguide.photographer.dashboard() },
        { title: 'Subir fotos', href: styleguide.photographer.uploads() },
    ],
};
