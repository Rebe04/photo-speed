import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

/**
 * Cambia el panel entre claro (por defecto) y oscuro. La opción «Sistema»
 * sigue en Ajustes → Apariencia. Las galerías públicas son siempre oscuras
 * y no lo usan (docs/BRAND.md §4.4).
 */
export function ThemeToggle({ className }: { className?: string }) {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';

    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            className={cn('size-11', className)}
            aria-label={isDark ? 'Usar modo claro' : 'Usar modo oscuro'}
            onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
        >
            {isDark ? <Sun className="size-5" /> : <Moon className="size-5" />}
        </Button>
    );
}
