import { Link, usePage } from '@inertiajs/react';
import { Logo } from '@/components/brand/logo';
import { CartButton } from '@/components/public/cart';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register } from '@/routes';
import styleguide from '@/routes/styleguide';

const linkClass =
    'inline-flex h-11 items-center rounded-md px-3 text-sm font-medium text-foreground/80 transition-colors duration-(--motion-instant) hover:text-foreground';

/** Encabezado público: logo, enlaces y carrito (solo en la demo). Siempre oscuro, como las galerías. */
export function SiteHeader() {
    const page = usePage();
    const isDemo = page.url.startsWith('/styleguide');

    return (
        <header className="sticky top-0 z-40 border-b border-border bg-background">
            <div className="mx-auto flex h-14 max-w-7xl items-center justify-between gap-3 px-4 sm:h-16 sm:px-6 lg:px-10">
                <Link
                    href={isDemo ? styleguide.home() : home()}
                    className="-ml-1 rounded-sm p-1 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    aria-label="PhotoSpeed, inicio"
                >
                    <Logo className="h-5 w-auto sm:h-6" />
                </Link>

                <nav className="flex items-center gap-1">
                    <Link
                        href={register({ query: { como: 'fotografo' } })}
                        className={cn(linkClass, 'hidden sm:inline-flex')}
                    >
                        Vende tus fotos
                    </Link>
                    {page.props.auth.user ? (
                        <Link href={dashboard()} className={linkClass}>
                            Mi panel
                        </Link>
                    ) : (
                        <Link href={login()} className={linkClass}>
                            Ingresar
                        </Link>
                    )}
                    {/* El carrito de la demo vive en sessionStorage con fotos de
                        ejemplo: en las rutas reales aparece con la tarea 1.13. */}
                    {isDemo && <CartButton />}
                </nav>
            </div>
        </header>
    );
}
