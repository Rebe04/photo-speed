import { Camera, RotateCcw } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { FrameCorners } from '@/components/brand/frame-corners';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type SelfiePickerProps = {
    /** Nombre del campo en el formulario. */
    name?: string;
    invalid?: boolean;
    describedBy?: string;
    className?: string;
};

/**
 * Elige el selfie (docs/ESPECIFICACION.md §6): del carrete o de la cámara,
 * con una vista previa dentro de las esquinas de encuadre. Sin `capture`: en
 * el celular también deja elegir una foto de la carrera. La vista previa no
 * sale del navegador.
 */
export function SelfiePicker({
    name = 'selfie',
    invalid = false,
    describedBy,
    className,
}: SelfiePickerProps) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(null);

    useEffect(() => {
        return () => {
            if (preview) {
                URL.revokeObjectURL(preview);
            }
        };
    }, [preview]);

    return (
        <div className={cn('flex flex-col items-center gap-3', className)}>
            <FrameCorners
                size={16}
                className={cn(
                    'flex aspect-square w-40 items-center justify-center overflow-hidden rounded-sm bg-muted',
                    invalid
                        ? '[&_span]:border-destructive-foreground'
                        : '[&_span]:border-muted-foreground/60',
                )}
            >
                {preview ? (
                    <img
                        src={preview}
                        alt="Tu selfie"
                        className="size-full object-cover"
                    />
                ) : (
                    <Camera className="size-8 text-muted-foreground" />
                )}
            </FrameCorners>

            <input
                ref={input}
                id={id}
                type="file"
                name={name}
                accept="image/jpeg,image/png,image/webp"
                className="sr-only"
                aria-invalid={invalid || undefined}
                aria-describedby={describedBy}
                onChange={(event) => {
                    const file = event.target.files?.[0];
                    setPreview(file ? URL.createObjectURL(file) : null);
                }}
            />
            <Button
                type="button"
                variant="outline"
                size="lg"
                className="h-12 w-full bg-transparent text-base"
                onClick={() => input.current?.click()}
            >
                {preview ? <RotateCcw /> : <Camera />}
                {preview ? 'Cambiar la foto' : 'Elegir o tomar un selfie'}
            </Button>
        </div>
    );
}
