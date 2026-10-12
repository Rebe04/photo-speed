import { formatFigure } from '@/components/motion/number-roll';
import { cn } from '@/lib/utils';
import type { PhotographerFigures } from '@/types/sales';

type PhotographerFiguresListProps = {
    rows: PhotographerFigures[];
    className?: string;
};

/**
 * Los fotógrafos de un evento con sus fotos subidas y vendidas (1.17). En
 * el ranking lleva el puesto y lo ganado, y solo el nombre de quien lo
 * mira: los demás salen como «Fotógrafo N». El organizador ve los nombres,
 * sin puesto ni lo ganado. Sin movimiento: es una tabla (docs/BRAND.md §9.4).
 */
export function PhotographerFiguresList({
    rows,
    className,
}: PhotographerFiguresListProps) {
    const withEarned = rows.some((row) => row.earned !== undefined);

    return (
        <ol className={cn('divide-y rounded-lg border bg-card', className)}>
            {rows.map((row, index) => {
                const name =
                    row.name ?? `Fotógrafo ${row.position ?? index + 1}`;

                return (
                    <li
                        key={row.position ?? `${index}-${name}`}
                        aria-current={row.isViewer ? 'true' : undefined}
                        className={cn(
                            'flex items-center gap-3 p-3 sm:px-4',
                            row.isViewer && 'bg-primary/5',
                        )}
                    >
                        {row.position !== undefined && (
                            <span className="w-8 shrink-0 text-figure text-lg text-muted-foreground">
                                {row.position}
                            </span>
                        )}
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-medium">
                                {name}
                                {row.isViewer && (
                                    <span className="ml-2 text-exif text-muted-foreground">
                                        Tú
                                    </span>
                                )}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                <span className="text-figure">
                                    {formatFigure(row.uploaded, 'thousands')}
                                </span>{' '}
                                {row.uploaded === 1
                                    ? 'foto subida'
                                    : 'fotos subidas'}
                            </p>
                        </div>
                        <div className="text-right">
                            <p className="text-figure">
                                {formatFigure(row.sold, 'thousands')}
                                <span className="ml-1 text-sm text-muted-foreground">
                                    {row.sold === 1 ? 'vendida' : 'vendidas'}
                                </span>
                            </p>
                            {withEarned && row.earned !== undefined && (
                                <p className="text-figure text-sm text-muted-foreground">
                                    {formatFigure(row.earned, 'cop')}
                                </p>
                            )}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}
