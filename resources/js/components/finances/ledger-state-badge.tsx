import {
    CircleCheck,
    Clock,
    Hourglass,
    PackageOpen,
    Wallet,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { LedgerEntryState } from '@/types';

const states = {
    pending: {
        label: 'Pendiente',
        icon: Clock,
        className: 'text-muted-foreground',
    },
    held: {
        label: 'Hasta repartir el paquete',
        icon: PackageOpen,
        className: 'text-muted-foreground',
    },
    available: {
        label: 'Disponible',
        icon: Wallet,
        className: 'text-success-foreground',
    },
    reserved: {
        label: 'En liquidación',
        icon: Hourglass,
        className: 'text-warning-foreground',
    },
    paid: {
        label: 'Pagado',
        icon: CircleCheck,
        className: 'text-success-foreground',
    },
} as const;

/**
 * Cómo cuenta una parte del libro (tarea 1.18). Ícono y texto, nunca solo
 * color (docs/BRAND.md §4.3).
 */
export function LedgerStateBadge({
    state,
    className,
}: {
    state: LedgerEntryState;
    className?: string;
}) {
    const { label, icon: Icon, className: tone } = states[state];

    return (
        <Badge variant="outline" className={cn('gap-1.5', className)}>
            <Icon aria-hidden className={tone} />
            {label}
        </Badge>
    );
}
