import { CircleCheck, CircleX, Clock } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { EnrollmentStatus } from '@/types/events';

const statuses = {
    pending: {
        label: 'En revisión',
        icon: Clock,
        className: 'text-warning-foreground',
    },
    approved: {
        label: 'Inscrito',
        icon: CircleCheck,
        className: 'text-success-foreground',
    },
    rejected: {
        label: 'No aprobado',
        icon: CircleX,
        className: 'text-destructive-foreground',
    },
} as const;

/**
 * Estado de la inscripción de un fotógrafo a un evento. Ícono y texto,
 * nunca solo color (docs/BRAND.md §4.3).
 */
export function EnrollmentStatusBadge({
    status,
    className,
}: {
    status: EnrollmentStatus;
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
