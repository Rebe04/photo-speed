import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, ShoppingBag } from 'lucide-react';
import { Logo } from '@/components/brand/logo';
import { CartButton } from '@/components/public/cart';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register } from '@/routes';
import { index as purchases } from '@/routes/purchases';

const linkClass =
    'inline-flex h-11 items-center rounded-md px-3 text-sm font-medium text-foreground/80 transition-colors duration-(--motion-instant) hover:text-foreground';

/**
 * Encabezado público: logo, enlaces y carrito. Siempre oscuro, como las
 * galerías. Con sesión, «Mis compras» (1.16) y el menú de la cuenta: Ajustes,
 * cerrar sesión y, para quien vende, organiza o administra, su panel. El
 * competidor no tiene otro lugar para salir: su panel es Mis compras.
 */
export function SiteHeader() {
    const page = usePage();
    const user = page.props.auth.user;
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
                    {/* Con sesión no lleva a ningún lado: el rol de fotógrafo se elige al registrarse (§2.1). */}
                    {!user && (
                        <Link
                            href={register({ query: { como: 'fotografo' } })}
                            className={cn(linkClass, 'hidden sm:inline-flex')}
                        >
                            Vende tus fotos
                        </Link>
                    )}
                    {user ? (
                        <>
                            <Link
                                href={purchases()}
                                className={cn(
                                    linkClass,
                                    'hidden sm:inline-flex',
                                )}
                            >
                                Mis compras
                            </Link>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        className="inline-flex size-11 items-center justify-center rounded-full focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                        aria-label="Tu cuenta"
                                        data-test="site-user-menu"
                                    >
                                        <span className="flex size-8">
                                            <UserInfo user={user} avatarOnly />
                                        </span>
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    className="w-60"
                                    align="end"
                                >
                                    <UserMenuContent
                                        user={user}
                                        links={
                                            <>
                                                <DropdownMenuItem asChild>
                                                    <Link
                                                        className="block w-full cursor-pointer"
                                                        href={purchases()}
                                                    >
                                                        <ShoppingBag className="mr-2" />
                                                        Mis compras
                                                    </Link>
                                                </DropdownMenuItem>
                                                {hasPanel && (
                                                    <DropdownMenuItem asChild>
                                                        <Link
                                                            className="block w-full cursor-pointer"
                                                            href={dashboard()}
                                                        >
                                                            <LayoutGrid className="mr-2" />
                                                            Mi panel
                                                        </Link>
                                                    </DropdownMenuItem>
                                                )}
                                            </>
                                        }
                                    />
                                </DropdownMenuContent>
                            </DropdownMenu>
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
