import { Head, Link, router } from '@inertiajs/react';
import { LazyMotion, domMax } from 'motion/react';
import { ArrowLeft, Images, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import EmptyPackagePhotosController from '@/actions/App/Http/Controllers/Packages/EmptyPackagePhotosController';
import { EmptyState } from '@/components/empty-state';
import { PhotoPicker } from '@/components/public/photo-picker';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDeadline } from '@/lib/format';
import packages from '@/routes/packages';
import type { EventPhoto, Pagination, PublicEvent } from '@/types/media';

type ChoosePhotosProps = {
    event: PublicEvent;
    photos: EventPhoto[];
    pagination: Pagination;
    package: { id: number; deadline: string | null; maxPhotos: number };
    errors?: Record<string, string>;
};

/**
 * Paso 2 del paquete sin fotos (EmptyPackagePhotosController, §3.3, tarea
 * 1.15b): el comprador revisa las fotos sin identificar del evento y elige
 * hasta 20 en las que sale. Lo elegido sigue marcado al cambiar de página.
 */
export default function ChoosePhotos({
    event,
    photos,
    pagination,
    package: pkg,
    errors = {},
}: ChoosePhotosProps) {
    const [selected, setSelected] = useState<number[]>([]);
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);
    const error = errors.photos ?? errors.package;

    const toggle = (photo: EventPhoto) =>
        setSelected((current) =>
            current.includes(photo.id)
                ? current.filter((id) => id !== photo.id)
                : [...current, photo.id].slice(0, pkg.maxPhotos),
        );

    const submit = () =>
        router.post(
            EmptyPackagePhotosController.store.url(pkg.id),
            { photos: selected },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setConfirming(false);
                },
            },
        );

    return (
        // El arrastre del visor necesita domMax, como en los resultados.
        <LazyMotion features={domMax}>
            <Head title={`Elige tus fotos · ${event.name}`} />

            <div className="mx-auto max-w-7xl px-4 pt-6 pb-40 sm:px-6 lg:px-10 lg:pt-10">
                <Link
                    href={packages.show(pkg.id)}
                    className="inline-flex h-11 items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft aria-hidden className="size-4" />
                    Tu paquete
                </Link>

                <header className="mt-2 flex max-w-2xl flex-col gap-2">
                    <h1 className="font-display text-4xl leading-none font-extrabold uppercase font-stretch-semi-expanded sm:text-5xl">
                        Elige tus fotos
                    </h1>
                    <p className="text-foreground/85">
                        Fotos de {event.name} en las que no identificamos ningún
                        dorsal. Elige hasta {pkg.maxPhotos} en las que sales:
                        quedan en tu paquete
                        {pkg.deadline &&
                            `. Tienes hasta el ${formatDeadline(pkg.deadline)}`}
                        .
                    </p>
                </header>

                {error && (
                    <StatusNotice
                        tone="error"
                        title="No pudimos agregar tus fotos"
                        className="mt-6 max-w-2xl"
                    >
                        {error}
                    </StatusNotice>
                )}

                {photos.length === 0 ? (
                    <EmptyState
                        icon={Images}
                        title="No hay fotos sin identificar"
                        description="Todas las fotos del evento tienen dorsal."
                        className="mt-8"
                    />
                ) : (
                    <PhotoPicker
                        key={pagination.currentPage}
                        className="mt-8"
                        photos={photos}
                        selected={selected}
                        max={pkg.maxPhotos}
                        onToggle={toggle}
                    />
                )}

                {pagination.lastPage > 1 && (
                    <nav
                        aria-label="Páginas"
                        className="mt-10 flex flex-wrap items-center justify-between gap-3"
                    >
                        <p className="text-sm text-muted-foreground">
                            Fotos{' '}
                            <span className="text-figure">
                                {pagination.from}–{pagination.to}
                            </span>{' '}
                            de{' '}
                            <span className="text-figure">
                                {pagination.total}
                            </span>
                        </p>
                        <div className="flex gap-2">
                            <PageLink href={pagination.prevUrl}>
                                Anterior
                            </PageLink>
                            <PageLink href={pagination.nextUrl}>
                                Siguiente
                            </PageLink>
                        </div>
                    </nav>
                )}
            </div>

            {/* Lo elegido, siempre a la vista: se elige en varias páginas. */}
            <div className="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 sm:px-2 lg:px-6">
                    <p className="text-sm" aria-live="polite">
                        <span className="text-figure text-base">
                            {selected.length}
                        </span>{' '}
                        de {pkg.maxPhotos} elegidas
                    </p>
                    <Button
                        size="lg"
                        className="h-12 text-base"
                        disabled={selected.length === 0}
                        onClick={() => setConfirming(true)}
                    >
                        Agregar a mi paquete
                    </Button>
                </div>
            </div>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogTitle>
                        ¿Agregar {selected.length}{' '}
                        {selected.length === 1 ? 'foto' : 'fotos'} a tu paquete?
                    </DialogTitle>
                    <DialogDescription>
                        Es definitivo: con ellas repartimos lo que pagaste entre
                        los fotógrafos que las tomaron, y ya no podrás pedir la
                        devolución.
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="secondary">
                                Volver
                            </Button>
                        </DialogClose>
                        <Button disabled={processing} onClick={submit}>
                            {processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Agregar a mi paquete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </LazyMotion>
    );
}

function PageLink({
    href,
    children,
}: {
    href: string | null;
    children: ReactNode;
}) {
    if (href === null) {
        return (
            <Button variant="outline" disabled className="h-11 bg-transparent">
                {children}
            </Button>
        );
    }

    // Conserva lo elegido al cambiar de página.
    return (
        <Button asChild variant="outline" className="h-11 bg-transparent">
            <Link href={href} preserveState>
                {children}
            </Link>
        </Button>
    );
}
