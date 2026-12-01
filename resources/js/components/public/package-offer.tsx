import { Check } from 'lucide-react';
import { formatFigure } from '@/components/motion/number-roll';
import { CartToast } from '@/components/public/cart-toast';
import { PackagePrice } from '@/components/public/package-price';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { PublicEvent } from '@/types/media';

type OfferEvent = Pick<
    PublicEvent,
    | 'photoPrice'
    | 'packagePrice'
    | 'regularPackagePrice'
    | 'presaleOpen'
    | 'presaleEndsAt'
>;

/**
 * Oferta del paquete arriba de los resultados (especificación §4.3): su
 * precio vigente, lo que costarían las fotos sueltas y lo que se ahorra.
 * La usan los resultados por dorsal y por selfie.
 */
export function PackageOffer({
    event,
    photoCount,
    includes,
    className,
}: {
    event: OfferEvent;
    /** Fotos que cubre el paquete: al menos una, porque solo se vende con fotos (§3.3). */
    photoCount: number;
    /** Qué fotos suma después, para cerrar «Incluye las fotos … que se agreguen después». */
    includes: string;
    className?: string;
}) {
    const presale = event.presaleOpen;
    const separately = event.photoPrice * photoCount;
    const savings = Math.max(separately - event.packagePrice, 0);

    return (
        <section
            className={cn(
                'max-w-2xl rounded-lg border border-foreground/25 bg-card p-4',
                className,
            )}
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <p className="font-medium">
                    {presale
                        ? 'Todas tus fotos, en preventa'
                        : 'Todas tus fotos'}
                </p>
                <PackagePrice event={event} align="start" />
            </div>
            <p className="mt-2 text-sm text-muted-foreground">
                {photoCount === 1
                    ? 'La foto suelta costaría'
                    : `Las ${photoCount} fotos sueltas costarían`}{' '}
                <span className="text-figure">
                    {formatFigure(separately, 'cop')}
                </span>
                .
            </p>
            {savings > 0 && (
                <p className="mt-1 font-semibold">
                    Ahorras:{' '}
                    <span className="text-figure">
                        {formatFigure(savings, 'cop')}
                    </span>
                </p>
            )}
            <p className="mt-2 text-sm text-muted-foreground">
                Incluye las fotos {includes} que se agreguen después.
            </p>
        </section>
    );
}

/**
 * En lugar de la oferta del paquete cuando las fotos no llegan al mínimo del
 * evento (§3.3, 1.40): con menos fotos, sueltas salen más baratas.
 */
export function PackageMinimumNote({
    minimum,
    className,
}: {
    /** Fotos desde las que se ofrece el paquete (`packageMinPhotos`). */
    minimum: number;
    className?: string;
}) {
    return (
        <p className={cn('max-w-2xl text-sm text-muted-foreground', className)}>
            El paquete se ofrece desde {minimum} fotos. Las tuyas se compran
            sueltas.
        </p>
    );
}

/**
 * Barra del paquete: fija abajo, siempre al alcance del pulgar. La página
 * deja espacio debajo de su contenido (pb-40).
 */
export function PackageBar({
    event,
    photoCount,
    inCart,
    confirmation,
    onAdd,
    onOpenCart,
}: {
    event: OfferEvent;
    photoCount: number;
    inCart: boolean;
    /** Mensaje de CartToast al agregar algo al carrito. */
    confirmation: string | null;
    onAdd: () => void;
    onOpenCart: () => void;
}) {
    return (
        <div className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-background pb-[env(safe-area-inset-bottom)]">
            <CartToast
                message={confirmation}
                className="absolute -top-12 left-1/2 -translate-x-1/2"
            />
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-10">
                <div className="min-w-0">
                    <p className="truncate text-sm font-medium">
                        {event.presaleOpen ? 'Paquete en preventa' : 'Paquete'}
                        {photoCount > 0 &&
                            ` · ${photoCount} ${photoCount === 1 ? 'foto' : 'fotos'}`}
                    </p>
                    <p className="text-figure text-lg leading-tight">
                        {formatFigure(event.packagePrice, 'cop')}
                    </p>
                </div>
                {inCart ? (
                    <Button
                        variant="outline"
                        size="lg"
                        className="h-12 min-w-40 bg-transparent px-5"
                        onClick={onOpenCart}
                    >
                        <Check className="text-success-foreground" />
                        Ver carrito
                    </Button>
                ) : (
                    <Button
                        size="lg"
                        className="h-12 min-w-40 px-5 text-base"
                        onClick={onAdd}
                    >
                        Agregar paquete
                    </Button>
                )}
            </div>
        </div>
    );
}
