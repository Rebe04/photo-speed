import { Check } from 'lucide-react';
import { useState } from 'react';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { PhotoViewer } from '@/components/public/photo-viewer';
import { Button } from '@/components/ui/button';
import { formatCameraTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { EventPhoto } from '@/types/media';

type PhotoPickerProps = {
    photos: EventPhoto[];
    /** Ids de las fotos elegidas, también las de otras páginas. */
    selected: number[];
    /** Cuántas se pueden elegir en total. */
    max: number;
    onToggle: (photo: EventPhoto) => void;
    className?: string;
};

/**
 * Elegir fotos en vez de comprarlas (el paquete sin fotos, §3.3, 1.15b):
 * la grilla de la galería con un botón «Elegir» bajo cada foto, y la vista
 * ampliada para revisar si uno sale. Con el máximo elegido, las demás no se
 * pueden elegir hasta soltar alguna.
 */
export function PhotoPicker({
    photos,
    selected,
    max,
    onToggle,
    className,
}: PhotoPickerProps) {
    const [open, setOpen] = useState<number | null>(null);
    const full = selected.length >= max;

    const toggle = (photo: EventPhoto, large = false) => {
        const chosen = selected.includes(photo.id);

        return (
            <Button
                type="button"
                variant={chosen ? 'default' : 'outline'}
                size={large ? 'lg' : 'default'}
                className={cn(
                    'w-full',
                    large ? 'h-12 text-base' : 'mt-2 h-11',
                    !chosen && 'bg-transparent',
                )}
                aria-pressed={chosen}
                disabled={!chosen && full}
                onClick={() => onToggle(photo)}
            >
                {chosen && <Check aria-hidden />}
                {chosen ? 'Elegida' : 'Elegir'}
            </Button>
        );
    };

    return (
        <>
            <ul
                className={cn(
                    'grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 lg:grid-cols-4',
                    className,
                )}
            >
                {photos.map((photo, index) => {
                    const chosen = selected.includes(photo.id);

                    return (
                        <li key={photo.id}>
                            <button
                                type="button"
                                data-photo-id={photo.id}
                                onClick={() => setOpen(index)}
                                className={cn(
                                    'relative block w-full overflow-hidden rounded-sm bg-muted ring-offset-2 ring-offset-background focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                                    chosen && 'ring-2 ring-primary',
                                )}
                                aria-label={`Ver foto ${index + 1} de ${photos.length} en grande`}
                            >
                                <ResponsiveImage
                                    picture={photo.image}
                                    sizes="(min-width: 1024px) 25vw, (min-width: 640px) 33vw, 50vw"
                                    priority={index < 2}
                                    className="aspect-[2/3] w-full object-cover"
                                />
                                {chosen && (
                                    <span className="absolute top-2 right-2 flex size-7 items-center justify-center rounded-full bg-primary text-primary-foreground">
                                        <Check aria-hidden className="size-4" />
                                    </span>
                                )}
                            </button>
                            <p className="mt-2 text-exif text-muted-foreground">
                                {formatCameraTime(photo.exif.takenAt)}
                            </p>
                            {toggle(photo)}
                        </li>
                    );
                })}
            </ul>

            <PhotoViewer
                photos={photos}
                index={open}
                onIndexChange={setOpen}
                onClose={() => setOpen(null)}
                price={0}
                cartState={() => 'available'}
                onAdd={() => {}}
                action={(photo) => toggle(photo, true)}
            />
        </>
    );
}
