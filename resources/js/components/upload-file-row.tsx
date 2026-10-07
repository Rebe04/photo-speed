import { m } from 'motion/react';
import { CircleCheck, FileImage, RotateCcw } from 'lucide-react';
import { memo } from 'react';
import { Button } from '@/components/ui/button';
import { formatMegabytes } from '@/lib/format';
import { duration } from '@/lib/motion';
import type { UploadItem, UploadStatus } from '@/lib/photo-upload-queue';
import { cn } from '@/lib/utils';

const statusLabel: Record<UploadStatus, string> = {
    queued: 'En cola',
    uploading: 'Subiendo',
    confirming: 'Confirmando',
    done: 'Lista',
    failed: 'No se pudo subir',
};

const barColor: Record<UploadStatus, string> = {
    queued: 'bg-foreground',
    uploading: 'bg-foreground',
    confirming: 'bg-foreground',
    done: 'bg-success',
    failed: 'bg-destructive',
};

function label(item: UploadItem): string {
    if (item.retrying) {
        return 'Reintentando…';
    }

    return item.status === 'uploading'
        ? `${item.progress} %`
        : statusLabel[item.status];
}

/**
 * Una foto en el subidor: nombre, peso, progreso y estado. Sin miniatura:
 * decodificar cientos de JPEG grandes en el celular la haría lenta. La
 * barra anima scaleX (no width) para no forzar layout.
 */
export const UploadFileRow = memo(function UploadFileRow({
    item,
    onRetry,
}: {
    item: UploadItem;
    onRetry: (id: number) => void;
}) {
    return (
        <li className="flex items-center gap-3 p-3 sm:px-4">
            <FileImage
                aria-hidden
                className="size-5 shrink-0 text-muted-foreground"
            />
            <div className="min-w-0 flex-1">
                <div className="flex items-baseline justify-between gap-2 text-sm">
                    <p className="truncate text-figure">{item.name}</p>
                    <p
                        className={cn(
                            'shrink-0 text-xs',
                            item.status === 'failed'
                                ? 'text-destructive-foreground'
                                : 'text-muted-foreground',
                        )}
                    >
                        {label(item)}
                    </p>
                </div>
                <div
                    className="mt-2 h-1 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label={`Progreso de ${item.name}`}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={item.progress}
                >
                    <m.div
                        className={cn(
                            'h-full origin-left',
                            barColor[item.status],
                        )}
                        initial={false}
                        animate={{
                            scaleX:
                                item.status === 'failed'
                                    ? 1
                                    : item.progress / 100,
                        }}
                        transition={{ duration: duration.fast, ease: 'linear' }}
                    />
                </div>
                <p className="mt-1 text-xs text-muted-foreground">
                    {item.error ?? formatMegabytes(item.size)}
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
                    onClick={() => onRetry(item.id)}
                >
                    <RotateCcw />
                </Button>
            )}
        </li>
    );
});
