import type { LucideIcon } from 'lucide-react';
import {
    CircleAlert,
    CircleCheck,
    CircleDashed,
    Hourglass,
} from 'lucide-react';
import { BibPhotoThumb } from '@/components/bib-review';
import { formatCameraTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { MyPhoto, MyPhotoState } from '@/types/photos';

const states: Record<
    MyPhotoState,
    { label: string; icon: LucideIcon; className: string }
> = {
    identified: {
        label: 'Identificada',
        icon: CircleCheck,
        className: 'text-success-foreground',
    },
    unidentified: {
        label: 'Sin identificar',
        icon: CircleDashed,
        className: 'text-muted-foreground',
    },
    // En un evento sin dorsales (1.23).
    ready: {
        label: 'Lista',
        icon: CircleCheck,
        className: 'text-success-foreground',
    },
    processing: {
        label: 'En proceso',
        icon: Hourglass,
        className: 'text-muted-foreground',
    },
    failed: {
        label: 'No se pudo leer',
        icon: CircleAlert,
        className: 'text-destructive-foreground',
    },
};

/**
 * Una foto de «Mis fotos» (tarea 1.17b), solo para verla: entera, con los
 * recuadros de sus dorsales confirmados, su estado (ícono y texto) y los
 * datos de la cámara. Al tocarla se amplía con lupa. Los dorsales los
 * identifican el organizador y el admin (§12, decisión 16).
 */
export function MyPhotoCard({
    photo,
    className,
}: {
    photo: MyPhoto;
    className?: string;
}) {
    const state = states[photo.state];
    const StateIcon = state.icon;
    const time = formatCameraTime(photo.takenAt);

    return (
        <figure
            className={cn(
                'flex min-w-0 flex-col overflow-hidden rounded-lg border bg-card',
                className,
            )}
        >
            <BibPhotoThumb
                photo={{
                    name: photo.name,
                    width: photo.width,
                    height: photo.height,
                    thumbUrl: photo.thumb?.src ?? null,
                    zoomUrl: photo.zoomUrl,
                    bibs: photo.bibs,
                }}
            >
                {photo.thumb === null && (
                    <span
                        className={cn(
                            'flex flex-col items-center gap-2 px-3 text-center text-xs',
                            state.className,
                        )}
                    >
                        <StateIcon aria-hidden className="size-5" />
                        {photo.state === 'failed'
                            ? 'No pudimos leer este archivo'
                            : 'Procesando'}
                    </span>
                )}
            </BibPhotoThumb>

            <figcaption className="grid gap-2 p-3">
                {photo.bibs.length > 0 ? (
                    <ul
                        aria-label="Dorsales confirmados"
                        className="flex flex-wrap gap-1"
                    >
                        {photo.bibs.map((bib) => (
                            <li
                                key={bib.id}
                                className="rounded-sm border px-1.5 text-figure text-sm leading-6 font-medium"
                            >
                                {bib.number}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p
                        className={cn(
                            'flex items-center gap-1.5 text-sm leading-6',
                            state.className,
                        )}
                    >
                        <StateIcon aria-hidden className="size-4 shrink-0" />
                        {state.label}
                    </p>
                )}
                <p className="truncate text-exif text-muted-foreground">
                    {[photo.name, time].filter(Boolean).join(' · ')}
                </p>
            </figcaption>
        </figure>
    );
}
