import { HeartHandshake } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

/**
 * Evento patrocinado (§3.6, tarea 1.28): el organizador pagó las fotos y
 * los competidores las descargan gratis. Ícono y texto, nunca solo color
 * (docs/BRAND.md §4.3).
 */
export function SponsoredBadge({ className }: { className?: string }) {
    return (
        <Badge variant="secondary" className={cn('gap-1.5', className)}>
            <HeartHandshake aria-hidden />
            Patrocinado
        </Badge>
    );
}
