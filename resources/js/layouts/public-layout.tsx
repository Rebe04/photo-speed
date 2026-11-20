import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageTransition } from '@/components/page-transition';
import { CartProvider } from '@/components/public/cart';
import { InAppBrowserNotice } from '@/components/public/in-app-browser-notice';
import { SiteFooter } from '@/components/public/site-footer';
import { SiteHeader } from '@/components/public/site-header';
import { useInAppBrowser } from '@/lib/in-app-browser';

/** El pago y la orden traen su propio aviso del navegador de la app (1.29). */
const OWN_NOTICE = ['public/checkout/show', 'public/orders/show'];

/**
 * Layout de las páginas públicas (inicio, evento, resultados). Siempre en modo
 * oscuro: el contenedor lleva la clase `dark` (docs/BRAND.md §4.4). Dentro
 * del navegador de Facebook o Instagram, una franja pide abrir la página en
 * Chrome o Safari (1.29).
 */
export default function PublicLayout({ children }: { children: ReactNode }) {
    const browser = useInAppBrowser();
    const { component } = usePage();

    return (
        <CartProvider>
            <div className="dark flex min-h-svh flex-col bg-background text-foreground">
                <SiteHeader />
                {browser && !OWN_NOTICE.includes(component) && (
                    <InAppBrowserNotice browser={browser} variant="banner" />
                )}
                <PageTransition className="flex flex-1 flex-col">
                    <main className="flex-1">{children}</main>
                </PageTransition>
                <SiteFooter />
            </div>
        </CartProvider>
    );
}
