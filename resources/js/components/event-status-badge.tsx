import {
    CircleCheck,
    CircleDot,
    CircleSlash,
    Lock,
    PencilLine,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { EventStatus } from '@/types/events';

const statuses = {
    draft: { label: 'Borrador', icon: PencilLine, className: '' },
    published: {
        label: 'Publicado',
        icon: CircleCheck,
        className: 'text-success-foreground',
    },
    selling: {
        label: 'En venta',
        icon: CircleDot,
        className: 'text-success-foreground',
    },
    closed: { label: 'Cerrado', icon: Lock, className: '' },
    // Lo canceló el superadmin (1.41): oculto y sin ventas.
    cancelled: {
        label: 'Cancelado',
        icon: CircleSlash,
        className: 'text-destructive-foreground',
    },
} as const;

/**
 * Estado del evento. Como pide la marca, nunca va solo con color: ícono y
 * texto (docs/BRAND.md §4.3).
 */
export function EventStatusBadge({
    status,
    className,
}: {
    status: EventStatus;
    className?: string;
}) {
    const { label, icon: Icon, className: tone } = statuses[status];

    return (
        <Badge variant="outline" className={cn('gap-1.5', className)}>
            <Icon aria-hidden className={tone} />
            {label}
        </Badge>
    );
}
