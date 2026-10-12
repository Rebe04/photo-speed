import { Link, usePage } from '@inertiajs/react';
import { Logo } from '@/components/brand/logo';
import { CartButton } from '@/components/public/cart';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register } from '@/routes';
import { index as purchases } from '@/routes/purchases';

const linkClass =
    'inline-flex h-11 items-center rounded-md px-3 text-sm font-medium text-foreground/80 transition-colors duration-(--motion-instant) hover:text-foreground';

/**
 * Encabezado público: logo, enlaces y carrito. Siempre oscuro, como las
 * galerías. Con sesión, «Mis compras» (1.16) y, para quien vende, organiza o
 * administra, su panel.
 */
export function SiteHeader() {
    const page = usePage();
    const hasPanel = page.props.auth.roles.some((role) => role !== 'athlete');

    return (
        <header className="sticky top-0 z-40 border-b border-border bg-background">
            <div className="mx-auto flex h-14 max-w-7xl items-center justify-between gap-3 px-4 sm:h-16 sm:px-6 lg:px-10">
                <Link
                    href={home()}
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
                        <>
                            {hasPanel && (
                                <Link
                                    href={dashboard()}
                                    className={cn(
                                        linkClass,
                                        'hidden sm:inline-flex',
                                    )}
                                >
                                    Mi panel
                                </Link>
                            )}
                            <Link href={purchases()} className={linkClass}>
                                Mis compras
                            </Link>
                        </>
                    ) : (
                        <Link href={login()} className={linkClass}>
                            Ingresar
                        </Link>
                    )}
                    <CartButton />
                </nav>
            </div>
        </header>
    );
}
