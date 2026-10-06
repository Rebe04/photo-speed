import { Link } from '@inertiajs/react';
import { FrameCorners } from '@/components/brand/frame-corners';
import { Logo } from '@/components/brand/logo';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/**
 * Layout de autenticación con la marca «Visor». En el celular, el logo, el
 * título y el formulario sobre papel (o grafito, si el usuario eligió el modo
 * oscuro). En escritorio, a la izquierda el visor sobre grafito, siempre
 * oscuro como el hero; a la derecha el formulario.
 *
 * Sin movimiento: es un formulario (docs/BRAND.md §9.4). Sin foto: las fotos
 * de muestra no están en el repositorio.
 */
export default function AuthBrandLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="grid min-h-svh bg-background lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <aside className="dark relative hidden flex-col justify-between bg-background p-10 text-foreground lg:flex">
                <FrameCorners
                    size={20}
                    className="absolute inset-6 [&_span]:border-paper/70"
                />
                <p className="relative flex items-center gap-2 text-exif text-muted-foreground">
                    <span
                        aria-hidden
                        className="size-1.5 rounded-full bg-rec"
                    />
                    REC
                </p>
                <div className="relative flex flex-col gap-4">
                    <p className="font-display text-6xl leading-[0.92] font-extrabold tracking-tight uppercase font-stretch-expanded xl:text-7xl">
                        Tu instante exacto.
                    </p>
                    <p className="max-w-sm text-foreground/80">
                        Fotos de tus eventos deportivos, tomadas por fotógrafos
                        de tu región.
                    </p>
                </div>
            </aside>

            <div className="flex flex-col px-4 pt-4 pb-10 sm:px-10 lg:justify-center lg:py-12">
                <div className="mx-auto flex w-full max-w-sm flex-col gap-8">
                    <Link
                        href={home()}
                        className="-ml-1 self-start rounded-sm p-1 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        aria-label="PhotoSpeed, inicio"
                    >
                        <Logo className="h-6 w-auto text-foreground" />
                    </Link>

                    <div className="flex flex-col gap-2">
                        <h1 className="font-display text-3xl leading-tight font-bold text-balance font-stretch-semi-expanded">
                            {title}
                        </h1>
                        {description && (
                            <p className="text-sm text-muted-foreground">
                                {description}
                            </p>
                        )}
                    </div>

                    {children}
                </div>
            </div>
        </div>
    );
}
