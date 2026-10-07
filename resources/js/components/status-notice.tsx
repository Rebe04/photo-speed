import { CircleAlert, CircleCheck, Clock } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type StatusTone = 'success' | 'warning' | 'error';

const tones = {
    success: { icon: CircleCheck, className: 'text-success-foreground' },
    warning: { icon: Clock, className: 'text-warning-foreground' },
    error: { icon: CircleAlert, className: 'text-destructive-foreground' },
} as const;

/**
 * Estado de una verificación o solicitud. Como pide la marca, el estado
 * nunca va solo con color: ícono, título y explicación.
 */
export function StatusNotice({
    tone,
    title,
    children,
    className,
}: {
    tone: StatusTone;
    title: string;
    children?: ReactNode;
    className?: string;
}) {
    const { icon: Icon, className: toneClass } = tones[tone];

    return (
        <div
            role="status"
            className={cn(
                'grid grid-cols-[1rem_1fr] gap-x-3 gap-y-1 rounded-lg border bg-card p-4 text-sm',
                className,
            )}
        >
            <Icon className={cn('mt-0.5 size-4', toneClass)} />
            <p className={cn('font-medium', toneClass)}>{title}</p>
            {children && (
                <div className="col-start-2 text-muted-foreground">
                    {children}
                </div>
            )}
        </div>
    );
}
