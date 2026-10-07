import { cn } from '@/lib/utils';
import type { Credit } from '@/types/media';

const linkClass = 'underline-offset-2 hover:underline focus-visible:underline';

/**
 * «Foto: Nombre». Las fotos de stock enlazan al autor y a la plataforma,
 * como piden sus condiciones de uso.
 */
export function PhotoCredit({
    credit,
    className,
}: {
    credit: Credit;
    className?: string;
}) {
    return (
        <p className={cn('text-exif', className)}>
            Foto:{' '}
            {credit.authorUrl ? (
                <a
                    href={credit.authorUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className={linkClass}
                >
                    {credit.author}
                </a>
            ) : (
                credit.author
            )}
            {credit.platform && (
                <>
                    {' en '}
                    <a
                        href={credit.platformUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={linkClass}
                    >
                        {credit.platform}
                    </a>
                </>
            )}
        </p>
    );
}
