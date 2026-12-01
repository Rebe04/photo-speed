import { router } from '@inertiajs/react';
import { Gift, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import CheckoutController from '@/actions/App/Http/Controllers/PublicEvents/CheckoutController';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { PackageOwner } from '@/components/public/cart';

/**
 * Aviso del evento patrocinado (§3.6, tarea 1.28): el organizador pagó las
 * fotos y el competidor se lleva las suyas gratis. Sin `includes`, es la
 * franja de la página del evento; con él, la oferta arriba de los
 * resultados, en lugar de la del paquete.
 */
export function SponsoredOffer({
    photoCount,
    includes,
    className,
}: {
    /** Fotos que encontró la búsqueda. */
    photoCount?: number;
    /** Qué fotos suma después, para cerrar «Incluye las fotos … que se agreguen después». */
    includes?: string;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'flex max-w-2xl gap-3 rounded-lg border border-foreground/25 bg-card p-4',
                className,
            )}
        >
            <Gift aria-hidden className="mt-0.5 size-5 shrink-0" />
            <div className="grid gap-1">
                <p className="font-medium">
                    Fotos gratis: cortesía del organizador
                </p>
                <p className="text-sm text-muted-foreground">
                    {includes
                        ? `${photoCount === 1 ? 'Tu foto es tuya' : 'Todas tus fotos son tuyas'} sin pagar. Incluye las fotos ${includes} que se agreguen después.`
                        : 'Busca tus fotos y descárgalas sin pagar. Solo te pedimos tu correo para enviártelas.'}
                </p>
            </div>
        </section>
    );
}

/**
 * Barra de la descarga gratis, fija abajo como la del paquete: lleva el
 * paquete del dorsal o de la persona directo al resumen, sin pasar por el
 * carrito. Ahí se deja el correo y se aceptan los términos.
 */
export function FreeDownloadBar({
    eventSlug,
    owner,
    photoCount,
}: {
    eventSlug: string;
    owner: PackageOwner;
    photoCount: number;
}) {
    const [processing, setProcessing] = useState(false);

    const download = () => {
        router.post(
            CheckoutController.store.url(eventSlug),
            {
                items: [
                    {
                        id: `package-${eventSlug}-${owner.person !== null ? `person-${owner.person}` : owner.bib}`,
                        type: 'package',
                        bib: owner.bib,
                        person: owner.person,
                    },
                ],
            },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <div className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-background pb-[env(safe-area-inset-bottom)]">
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-10">
                <div className="min-w-0">
                    <p className="truncate text-sm font-medium">
                        Todas tus fotos
                        {photoCount > 0 &&
                            ` · ${photoCount} ${photoCount === 1 ? 'foto' : 'fotos'}`}
                    </p>
                    <p className="text-figure text-lg leading-tight">Gratis</p>
                </div>
                <Button
                    size="lg"
                    className="h-12 min-w-40 px-5 text-base"
                    disabled={processing}
                    onClick={download}
                >
                    {processing && <LoaderCircle className="animate-spin" />}
                    Descargar gratis
                </Button>
            </div>
        </div>
    );
}
