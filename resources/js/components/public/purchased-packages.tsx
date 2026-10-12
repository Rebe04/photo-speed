import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { StatusNotice } from '@/components/status-notice';
import type { StatusTone } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { formatCop, formatDeadline } from '@/lib/format';
import { cn } from '@/lib/utils';
import type {
    PurchasedPackage,
    PurchasedPackageState,
} from '@/types/purchases';

const tones: Record<PurchasedPackageState, StatusTone> = {
    collecting: 'warning',
    complete: 'success',
    empty: 'warning',
    refunded: 'warning',
    expired: 'error',
};

/**
 * Cómo va cada paquete comprado (Mis compras y la orden pagada, tarea
 * 1.16): si le siguen llegando fotos, si quedó sin fotos y qué hacer, o cómo
 * se resolvió (§3.3).
 */
export function PurchasedPackages({
    packages,
    className,
}: {
    packages: PurchasedPackage[];
    className?: string;
}) {
    if (packages.length === 0) {
        return null;
    }

    return (
        <div className={cn('flex flex-col gap-3', className)}>
            {packages.map((pkg) => (
                <StatusNotice
                    key={pkg.id}
                    tone={tones[pkg.state]}
                    title={packageTitle(pkg)}
                >
                    <PackageDetail pkg={pkg} />
                </StatusNotice>
            ))}
        </div>
    );
}

function packageTitle(pkg: PurchasedPackage): string {
    const name = pkg.bib
        ? `Paquete del dorsal ${pkg.bib}`
        : 'Paquete por selfie';

    if (pkg.state === 'refunded' || pkg.state === 'expired') {
        return name;
    }

    return `${name} · ${pkg.photoCount} ${pkg.photoCount === 1 ? 'foto' : 'fotos'}`;
}

function PackageDetail({ pkg }: { pkg: PurchasedPackage }) {
    switch (pkg.state) {
        case 'collecting':
            return pkg.uploadClosesAt &&
                new Date(pkg.uploadClosesAt) > new Date() ? (
                <>
                    Siguen llegando fotos hasta el{' '}
                    {formatDeadline(pkg.uploadClosesAt)}, cuando cierra la
                    subida. Aparecen aquí solas.
                </>
            ) : (
                <>
                    Cerró la subida y estamos terminando de procesar las últimas
                    fotos del evento. Aparecen aquí solas.
                </>
            );
        case 'complete':
            return <>Ya llegaron todas las fotos del paquete.</>;
        case 'empty':
            return (
                <span className="flex flex-col items-start gap-3">
                    <span>
                        Cerró la subida y no encontramos fotos de tu paquete.
                        Búscate con un selfie, elige tus fotos sin identificar o
                        pide la devolución.
                    </span>
                    {pkg.url && (
                        <Button asChild variant="outline" className="h-11">
                            <Link href={pkg.url}>
                                Encontrar mis fotos
                                <ArrowRight aria-hidden />
                            </Link>
                        </Button>
                    )}
                </span>
            );
        case 'refunded':
            return (
                <>
                    Pediste la devolución: te devolvemos{' '}
                    <span className="text-figure text-foreground">
                        {formatCop(pkg.refundAmount ?? 0)}
                    </span>
                    .
                </>
            );
        case 'expired':
            return (
                <>El paquete quedó sin fotos y pasó el plazo para resolverlo.</>
            );
    }
}
