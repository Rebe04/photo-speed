import { Clock } from 'lucide-react';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';

/**
 * Aviso de la página del evento antes de que abran las ventas, si no hay
 * preventa (§3.1, 1.33): todavía no se buscan fotos. Con apertura
 * programada dice cuándo; con la manual, que vuelvan pronto.
 */
export function SalesOpeningNotice({
    opensAt,
    className,
}: {
    /** ISO 8601 de la apertura programada; null en la manual. */
    opensAt: string | null;
    className?: string;
}) {
    return (
        <div
            role="status"
            className={cn(
                'flex gap-3 rounded-lg border border-dashed border-border p-4',
                className,
            )}
        >
            <Clock
                aria-hidden
                className="mt-0.5 size-5 shrink-0 text-muted-foreground"
            />
            <div className="grid gap-1">
                <p className="font-medium">Estamos preparando tus fotos</p>
                <p className="text-sm text-muted-foreground">
                    {opensAt
                        ? `Las ventas abren el ${formatDateTime(opensAt)}.`
                        : 'Los fotógrafos siguen subiendo fotos. Vuelve pronto.'}
                </p>
            </div>
        </div>
    );
}
