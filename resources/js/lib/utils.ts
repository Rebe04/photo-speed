import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

// text-exif y text-figure son utilidades propias (app.css). Sin registrarlas,
// tailwind-merge las toma por un color de texto y las descarta al combinarlas
// con text-muted-foreground y similares.
const twMerge = extendTailwindMerge<'brand-type'>({
    extend: {
        classGroups: {
            'brand-type': ['text-exif', 'text-figure'],
        },
    },
});

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}
