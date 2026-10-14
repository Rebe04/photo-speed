import { Form } from '@inertiajs/react';
import { EyeOff, ImageOff } from 'lucide-react';
import { useState } from 'react';
import HiddenPhotoController from '@/actions/App/Http/Controllers/Admin/HiddenPhotoController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatShortDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ModeratedPhoto, PhotoStatus } from '@/types/media';

/** Por qué una foto que no está lista no se puede ocultar. */
const notForSale: Partial<Record<PhotoStatus, string>> = {
    uploaded:
        'Todavía se está procesando. Cuando esté lista, ya se puede ocultar.',
    processed:
        'Todavía se está procesando. Cuando esté lista, ya se puede ocultar.',
    failed: 'El archivo no es una foto legible: no se ve ni se vende.',
    duplicate: 'Es una foto repetida: no se ve ni se vende.',
};

/**
 * Una foto para ocultarla por un reclamo (tarea 1.19b): su número, su
 * evento y su fotógrafo. Lista, se oculta con un motivo; oculta, dice
 * cuándo, quién y por qué, y se vuelve a mostrar. Las dos acciones piden
 * confirmarla en un diálogo.
 */
export function ModeratedPhotoCard({
    photo,
    className,
}: {
    photo: ModeratedPhoto;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'grid grid-cols-[5rem_1fr] gap-4 rounded-lg border bg-card p-4 sm:grid-cols-[7rem_1fr]',
                className,
            )}
        >
            {photo.thumb ? (
                <img
                    src={photo.thumb.src}
                    width={photo.thumb.width}
                    height={photo.thumb.height}
                    alt={`Foto N.º ${photo.id}, de ${photo.photographer}`}
                    loading="lazy"
                    className="aspect-square w-full rounded-md object-cover"
                />
            ) : (
                <div className="flex aspect-square w-full items-center justify-center rounded-md bg-muted text-muted-foreground">
                    <ImageOff aria-hidden className="size-6" />
                </div>
            )}

            <div className="grid min-w-0 content-start gap-3">
                <div className="grid gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <p className="text-exif font-medium">
                            Foto N.º {photo.id}
                        </p>
                        {photo.status === 'hidden' && (
                            <Badge variant="outline" className="gap-1.5">
                                <EyeOff
                                    aria-hidden
                                    className="text-warning-foreground"
                                />
                                Oculta
                            </Badge>
                        )}
                    </div>
                    <p className="truncate text-sm">
                        {photo.event.name} · {formatShortDate(photo.event.date)}
                    </p>
                    <p className="truncate text-sm text-muted-foreground">
                        De {photo.photographer} · {photo.name}
                    </p>
                </div>

                {photo.status === 'hidden' ? (
                    <>
                        {photo.reason && (
                            <p className="text-sm">
                                <span className="text-muted-foreground">
                                    Motivo:
                                </span>{' '}
                                {photo.reason}
                            </p>
                        )}
                        {photo.hiddenAt && (
                            <p className="text-sm text-muted-foreground">
                                Oculta el {formatShortDate(photo.hiddenAt)}
                                {photo.hiddenBy && ` por ${photo.hiddenBy}`}
                            </p>
                        )}
                        <UnhidePhotoDialog photo={photo} />
                    </>
                ) : photo.status === 'ready' ? (
                    <HidePhotoDialog photo={photo} />
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {notForSale[photo.status]}
                    </p>
                )}
            </div>
        </div>
    );
}

/** Ocultarla, con el motivo: quién reclamó, cuándo y por qué. */
function HidePhotoDialog({ photo }: { photo: ModeratedPhoto }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="destructive"
                    className="h-11 justify-self-start sm:h-9"
                >
                    <EyeOff />
                    Ocultar foto
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Ocultar la foto N.º {photo.id}</DialogTitle>
                <DialogDescription>
                    Deja de verse en el evento y de venderse. Quien ya la compró
                    la conserva. Puedes volver a mostrarla después.
                </DialogDescription>
                <Form
                    {...HiddenPhotoController.store.form(photo.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor={`reason-${photo.id}`}>
                                    Motivo
                                </Label>
                                <Textarea
                                    id={`reason-${photo.id}`}
                                    name="reason"
                                    required
                                    maxLength={500}
                                    placeholder="Quién reclamó, cuándo y por qué"
                                    aria-invalid={
                                        errors.reason ? true : undefined
                                    }
                                />
                                <InputError message={errors.reason} />
                            </div>
                            <InputError message={errors.photo} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Volver
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Ocultar foto
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** Volver a mostrarla: vuelve a verse y a venderse. */
function UnhidePhotoDialog({ photo }: { photo: ModeratedPhoto }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    className="h-11 justify-self-start sm:h-9"
                >
                    Mostrar de nuevo
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Mostrar la foto N.º {photo.id}</DialogTitle>
                <DialogDescription>
                    Vuelve a verse en el evento y a venderse.
                </DialogDescription>
                <Form
                    {...HiddenPhotoController.destroy.form(photo.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing, errors }) => (
                        <div className="grid gap-4">
                            <InputError message={errors.photo} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Volver
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    Mostrar de nuevo
                                </Button>
                            </DialogFooter>
                        </div>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
