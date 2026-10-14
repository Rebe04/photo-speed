import { StatusNotice } from '@/components/status-notice';
import type { StatusTone } from '@/components/status-notice';
import { formatDeadline } from '@/lib/format';
import { cn } from '@/lib/utils';
import type {
    PurchasedPackage,
    PurchasedPackageState,
} from '@/types/purchases';

const tones: Record<PurchasedPackageState, StatusTone> = {
    collecting: 'warning',
    complete: 'success',
};

/**
 * Cómo va cada paquete comprado (Mis compras y la orden pagada, tarea
 * 1.16): si le siguen llegando fotos o ya está completo (§3.3).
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
    }
}
