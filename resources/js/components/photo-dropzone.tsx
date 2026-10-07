import { FolderOpen, ImagePlus, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ChangeEvent, DragEvent } from 'react';
import { FrameCorners } from '@/components/brand/frame-corners';
import { Button } from '@/components/ui/button';
import { useIsMobile } from '@/hooks/use-mobile';
import { droppedFiles } from '@/lib/photo-files';
import { cn } from '@/lib/utils';

type PhotoDropzoneProps = {
    onFiles: (files: File[]) => void;
    /** Tipos que acepta el selector de archivos. */
    accept: string[];
    disabled?: boolean;
    /** Texto bajo el título: formato, peso máximo, cupo. */
    hint: string;
    className?: string;
};

/**
 * Zona del subidor para soltar la carpeta del evento o elegir fotos. En el
 * computador se arrastra la carpeta (con sus subcarpetas) o se elige con el
 * botón; en el celular se eligen las fotos de la galería.
 */
export function PhotoDropzone({
    onFiles,
    accept,
    disabled = false,
    hint,
    className,
}: PhotoDropzoneProps) {
    const filesInput = useRef<HTMLInputElement>(null);
    const folderInput = useRef<HTMLInputElement>(null);
    const [dragging, setDragging] = useState(false);
    const [reading, setReading] = useState(false);
    // En el celular no hay carpetas que arrastrar: se eligen de la galería.
    const isMobile = useIsMobile();

    function onChange(event: ChangeEvent<HTMLInputElement>) {
        const files = Array.from(event.target.files ?? []);
        event.target.value = '';

        if (files.length > 0) {
            onFiles(files);
        }
    }

    function onDragOver(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();

        if (!disabled) {
            event.dataTransfer.dropEffect = 'copy';
            setDragging(true);
        }
    }

    function onDragLeave(event: DragEvent<HTMLDivElement>) {
        // Pasar sobre un hijo también dispara dragleave.
        if (!event.currentTarget.contains(event.relatedTarget as Node | null)) {
            setDragging(false);
        }
    }

    async function onDrop(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();
        setDragging(false);

        if (disabled) {
            return;
        }

        setReading(true);

        try {
            const files = await droppedFiles(event.dataTransfer);

            if (files.length > 0) {
                onFiles(files);
            }
        } finally {
            setReading(false);
        }
    }

    return (
        <div
            onDragOver={onDragOver}
            onDragLeave={onDragLeave}
            onDrop={(event) => void onDrop(event)}
            className={cn(
                'flex flex-col items-center gap-4 rounded-lg border border-dashed p-6 text-center transition-colors sm:p-8',
                dragging && 'border-foreground bg-muted/60',
                disabled && 'opacity-60',
                className,
            )}
        >
            <FrameCorners
                size={8}
                className={cn(
                    'flex size-12 items-center justify-center',
                    !dragging && '[&_span]:border-muted-foreground/60',
                )}
            >
                <Upload aria-hidden className="size-5 text-muted-foreground" />
            </FrameCorners>
            <div>
                <p className="font-medium">
                    {isMobile
                        ? 'Elige las fotos del evento'
                        : reading
                          ? 'Leyendo la carpeta…'
                          : 'Arrastra aquí la carpeta del evento'}
                </p>
                <p className="mt-1 text-sm text-muted-foreground">{hint}</p>
            </div>

            <input
                ref={filesInput}
                type="file"
                multiple
                accept={accept.join(',')}
                className="sr-only"
                tabIndex={-1}
                aria-hidden
                onChange={onChange}
            />
            <input
                ref={(input) => {
                    folderInput.current = input;
                    // React no conoce el atributo; Chrome, Edge, Firefox y Safari sí.
                    input?.setAttribute('webkitdirectory', '');
                }}
                type="file"
                multiple
                className="sr-only"
                tabIndex={-1}
                aria-hidden
                onChange={onChange}
            />

            <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                {!isMobile && (
                    <Button
                        type="button"
                        size="lg"
                        className="h-11"
                        disabled={disabled || reading}
                        onClick={() => folderInput.current?.click()}
                    >
                        <FolderOpen aria-hidden />
                        Elegir carpeta
                    </Button>
                )}
                <Button
                    type="button"
                    size="lg"
                    variant={isMobile ? 'default' : 'outline'}
                    className="h-11"
                    disabled={disabled || reading}
                    onClick={() => filesInput.current?.click()}
                >
                    <ImagePlus aria-hidden />
                    Elegir fotos
                </Button>
            </div>
        </div>
    );
}
