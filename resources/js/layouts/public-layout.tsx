import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageTransition } from '@/components/page-transition';
import { CartProvider } from '@/components/public/cart';
import { SiteFooter } from '@/components/public/site-footer';
import { SiteHeader } from '@/components/public/site-header';

/**
 * Layout de las páginas públicas (inicio, evento, resultados). Siempre en modo
 * oscuro: el contenedor lleva la clase `dark` (docs/BRAND.md §4.4).
 */
export default function PublicLayout({ children }: { children: ReactNode }) {
    const isDemo = usePage().url.startsWith('/styleguide');

    return (
        <CartProvider>
            <div className="dark flex min-h-svh flex-col bg-background text-foreground">
                <SiteHeader />
                <PageTransition className="flex flex-1 flex-col">
                    <main className="flex-1">{children}</main>
                </PageTransition>
                <SiteFooter demo={isDemo} />
            </div>
        </CartProvider>
    );
}
