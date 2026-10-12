import { Link, usePage } from '@inertiajs/react';
import { LogoSymbol } from '@/components/brand/logo';
import { register } from '@/routes';
import faceDataErasure from '@/routes/face-data-erasure';
import legal from '@/routes/legal';

/** Pie público: marca y enlaces. */
export function SiteFooter() {
    // «Vende tus fotos» lleva al registro: con sesión no tiene a dónde ir (§2.1).
    const user = usePage().props.auth.user;

    return (
        <footer className="border-t border-border">
            <div className="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-10 sm:flex-row sm:items-end sm:justify-between sm:px-6 lg:px-10">
                <div className="flex flex-col gap-3">
                    <LogoSymbol className="size-7 text-foreground" />
                    <p className="max-w-xs text-sm text-muted-foreground">
                        Fotos de tus eventos deportivos, tomadas por fotógrafos
                        de tu región.
                    </p>
                </div>
                <div className="flex flex-col gap-2 text-sm sm:items-end">
                    {!user && (
                        <Link
                            href={register({ query: { como: 'fotografo' } })}
                            className="text-foreground/85 hover:text-foreground"
                        >
                            Vende tus fotos
                        </Link>
                    )}
                    <Link
                        href={faceDataErasure.show()}
                        className="text-foreground/85 hover:text-foreground"
                    >
                        Borrar mis datos
                    </Link>
                    <Link
                        href={legal.terms()}
                        className="text-foreground/85 hover:text-foreground"
                    >
                        Términos de uso
                    </Link>
                    <Link
                        href={legal.privacy()}
                        className="text-foreground/85 hover:text-foreground"
                    >
                        Tratamiento de datos
                    </Link>
                </div>
            </div>
        </footer>
    );
}
